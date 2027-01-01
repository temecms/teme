<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

it('stamps schema $comment @since next as the release version and reminds to regenerate references', function (): void {
    $folder = storage_path('framework/testing/file-headers-release-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($folder);

    $schema = $folder.'/fixture.schema.json';
    file_put_contents($schema, <<<'JSON'
{
    "title": "Fixture",
    "$comment": "@since next",
    "description": "A schema the release step should stamp."
}
JSON);

    $run = Process::path(base_path())->run([
        PHP_BINARY,
        'scripts/file-headers.php',
        'release',
        '9.9.9',
        '--path='.$folder,
    ]);

    expect($run->successful())->toBeTrue()
        ->and((string) file_get_contents($schema))->toContain('"$comment": "@since 9.9.9"')
        ->and((string) file_get_contents($schema))->not->toContain('"$comment": "@since next"')
        ->and($run->output())->toContain('Regenerate the generated references');

    File::deleteDirectory($folder);
});

it('stamps "since next" written in plain text, in PHP docblocks and schema descriptions, and check-release refuses it (issue 925)', function (): void {
    $folder = storage_path('framework/testing/file-headers-plain-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($folder);

    $source = $folder.'/Plain.php';
    file_put_contents($source, <<<'PHP'
<?php

/**
 * @param  int  $searches  how many searches ran (since next)
 * @param  int  $costs  what they cost; since next, also tax
 * @param  int  $later  left alone: since next release it moves
 */
PHP);
    $schema = $folder.'/fixture.schema.json';
    file_put_contents($schema, '{"description": "Turns texts into vectors (since next)."}');

    $check = fn () => Process::path(base_path())->run([PHP_BINARY, 'scripts/file-headers.php', 'check-release', '--path='.$folder]);

    expect($check()->failed())->toBeTrue()
        ->and($check()->errorOutput())->toContain('Plain.php');

    $run = Process::path(base_path())->run([PHP_BINARY, 'scripts/file-headers.php', 'release', '9.9.9', '--path='.$folder]);

    expect($run->successful())->toBeTrue()
        ->and((string) file_get_contents($source))->toContain('(since 9.9.9)')->toContain('since 9.9.9, also tax')->toContain('since next release it moves')
        ->and((string) file_get_contents($schema))->toContain('(since 9.9.9)')
        ->and($check()->successful())->toBeTrue();

    File::deleteDirectory($folder);
});

it('stamps core and plugin kit files with their own versions', function (): void {
    $folder = storage_path('framework/testing/file-headers-kit-'.bin2hex(random_bytes(4)));

    foreach (['app', 'packages/teme-contracts/src', 'packages/teme-contracts/schema', 'packages/teme-updater-stackstead/config', 'resources/js/kit'] as $path) {
        File::ensureDirectoryExists($folder.'/'.$path);
    }

    try {
        file_put_contents($folder.'/composer.json', json_encode([
            'repositories' => [[
                'url' => 'packages/teme-contracts',
                'options' => ['versions' => ['teme/contracts' => '1.24.0']],
            ]],
        ], JSON_THROW_ON_ERROR));
        $app = $folder.'/app/One.php';
        $contract = $folder.'/packages/teme-contracts/src/One.php';
        $schema = $folder.'/packages/teme-contracts/schema/one.json';
        file_put_contents($app, '<?php /** @since next */');
        file_put_contents($contract, '<?php /** @since next */');
        file_put_contents($schema, '{"$comment":"@since next"}');
        // The updaters and the admin's kit are Teme's too (issue 1745).
        $updater = $folder.'/packages/teme-updater-stackstead/config/one.php';
        $kit = $folder.'/resources/js/kit/one.ts';
        file_put_contents($updater, '<?php /** @since next */');
        file_put_contents($kit, '/** @since next */');

        $check = fn () => Process::path($folder)->run([PHP_BINARY, base_path('scripts/file-headers.php'), 'check-release']);
        expect($check()->errorOutput())->toContain('stackstead/config/one.php')->toContain('kit/one.ts');

        $result = Process::path($folder)->run([PHP_BINARY, base_path('scripts/file-headers.php'), 'release', '2.0.0']);

        expect($result->successful())->toBeTrue()
            ->and($check()->successful())->toBeTrue()
            ->and((string) file_get_contents($updater))->toContain('@since 2.0.0')
            ->and((string) file_get_contents($kit))->toContain('@since 2.0.0')
            ->and((string) file_get_contents($app))->toContain('@since 2.0.0')
            ->and((string) file_get_contents($contract))->toContain('@since 1.24.0')
            ->and((string) file_get_contents($schema))->toContain('@since 1.24.0');
    } finally {
        File::deleteDirectory($folder);
    }
});
