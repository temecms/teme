<?php

/**
 * `teme:plugins:check`: whether a plugin is fit to be released (issue 1790),
 * and the warning about a version that will stop being met (issue 1780).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\PluginCheck;
use App\Domain\Updates\TemeVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->folder = sys_get_temp_dir().'/teme-check-'.bin2hex(random_bytes(6));
    File::copyDirectory(base_path('docs/guides/developers/examples/plugins/first-plugin'), $this->folder);
    File::put($this->folder.'/README.md', '# First plugin');
    File::put($this->folder.'/CHANGELOG.md', '# Changes');

    $this->manifest = function (array $changes): void {
        $file = $this->folder.'/teme-plugin.json';
        File::put($file, (string) json_encode([...json_decode(File::get($file), true), ...$changes]));
    };
    $this->report = fn (): array => app(PluginCheck::class)->run($this->folder);
});

afterEach(function (): void {
    File::deleteDirectory($this->folder);
    PluginFixtures::forget();
});

it('passes a plugin with nothing wrong, from its folder, without enabling it', function (): void {
    expect(($this->report)())->toMatchArray(['errors' => [], 'warnings' => []]);

    $this->artisan('teme:plugins:check', ['plugin' => $this->folder])->expectsOutputToContain('The plugin passes.')->assertSuccessful();
});

it('names every problem, each file the manifest names and doesn’t have, and fails', function (): void {
    ($this->manifest)(['icon' => 'images/icon.svg', 'version' => 'one', 'screenshots' => ['images/one.png']]);
    File::put($this->folder.'/composer.json', (string) json_encode([...json_decode(File::get($this->folder.'/composer.json'), true), 'type' => 'library']));

    $errors = ($this->report)()['errors'];

    expect($errors)->toContain('composer.json must have "type": "teme-plugin".')
        ->toContain('The manifest names images/icon.svg, which isn’t in the package.')
        ->toContain('The manifest names images/one.png, which isn’t in the package.')
        ->and(collect($errors)->contains(fn (string $error): bool => str_contains($error, 'version')))->toBeTrue();

    $this->artisan('teme:plugins:check', ['plugin' => $this->folder])->assertFailed();
});

it('warns about a version that names Teme’s own, which a later Teme stops meeting', function (): void {
    config(['teme.version' => '4.4.0']);
    $kit = implode('.', array_slice(explode('.', (string) TemeVersion::kit()), 0, 2));

    ($this->manifest)(['requires' => ['teme' => '^4.0']]);
    expect(($this->report)())->errors->toBe([])
        ->warnings->toBe(["requires.teme \"^4.0\" names Teme’s own version, so it will stop working at a later Teme. Name the developer kit’s instead, such as \"^{$kit}\"."]);

    ($this->manifest)(['requires' => ['teme' => "^{$kit}"]]);
    expect(($this->report)()['warnings'])->toBe([]);
});

it('says when what a plugin calls worker-safe isn’t', function (): void {
    $class = collect(File::allFiles($this->folder.'/src'))->first();
    File::append($class->getPathname(), "\nfinal class Keeps { public static array \$kept = []; }\n");
    ($this->manifest)(['workerSafe' => true]);

    expect(($this->report)()['errors'])->toHaveCount(1)->{0}->toContain($class->getFilename());
});

it('finds a plugin of the site by its name or its code, and says when there is none', function (): void {
    PluginFixtures::use('mapper');

    expect(app(PluginCheck::class)->run('mapper')['plugin'])->toBe('tests/mapper')
        ->and(app(PluginCheck::class)->run('tests/mapper')['plugin'])->toBe('tests/mapper');

    Artisan::call('teme:plugins:check', ['plugin' => 'nothing-here', '--json' => true]);
    expect(json_decode(Artisan::output(), true)['errors'])->toBe(['There is no plugin, and no folder, called "nothing-here".']);
});
