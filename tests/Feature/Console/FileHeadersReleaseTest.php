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
