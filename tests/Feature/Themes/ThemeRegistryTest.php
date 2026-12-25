<?php

declare(strict_types=1);

use App\Domain\Themes\ManifestValidator;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Updates\TemeVersion;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;

beforeEach(fn () => config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/broken')]]));

it('finds themes in the configured folders and reads their manifests', function (): void {
    $good = app(ThemeRegistry::class)->find('good');

    expect($good)->not->toBeNull()
        ->and($good->usable())->toBeTrue()
        ->and($good->manifest->name())->toBe('Fixture Good')
        ->and($good->manifest->perPage())->toBe(10);
});

it('marks a theme with manifest errors as broken, and says what is wrong', function (): void {
    $broken = app(ThemeRegistry::class)->find('broken');

    expect($broken->usable())->toBeFalse()
        ->and($broken->errors)->toContain('The template "single-page-landing" is declared but views/templates/single-page-landing.blade.php does not exist.')
        ->and(implode("\n", $broken->errors))->toContain('requires Teme');
});

it('finds the default theme through Composer', function (): void {
    config(['teme.theme_paths' => []]);

    expect(app(ThemeRegistry::class)->find('default'))->not->toBeNull();
});

it('keeps the default theme usable on every 0.x and 1.x release, so an update never loses a site its theme', function (string $version): void {
    // No cached verdict: the manifest is read and checked against this version.
    config(['teme.theme_paths' => [], 'teme.version' => $version, 'teme.theme_cache' => sys_get_temp_dir().'/teme-themes-none-'.getmypid().'.php']);
    app()->forgetInstance(ThemeRegistry::class);

    $default = app(ThemeRegistry::class)->find('default');

    expect($default?->errors)->toBe([])
        ->and($default?->usable())->toBeTrue();
})->with(['0.1.0-rc.18', '0.1.0', '0.2.0-alpha.1', '0.2.0', '0.9.3', '1.0.0', '1.4.2']);

it('caches only Composer\'s themes, reads theme_paths live, and clears the cache', function (): void {
    // A per-process file: bootstrap/cache is shared by the parallel gate (I-441).
    $cache = sys_get_temp_dir().'/teme-themes-'.getmypid().'-'.uniqid().'.php';
    config(['teme.theme_cache' => $cache]);

    $this->artisan('teme:themes:cache')->assertSuccessful();

    expect(array_keys(require $cache))->toContain('default')->not->toContain('good')
        ->and(app(ThemeRegistry::class)->find('good'))->not->toBeNull();

    $this->artisan('teme:themes:clear')->assertSuccessful();

    expect(is_file($cache))->toBeFalse();
});

it('builds and clears the theme cache with optimize and optimize:clear', function (): void {
    expect(ServiceProvider::$optimizeCommands['teme-themes'] ?? null)->toBe('teme:themes:cache')
        ->and(ServiceProvider::$optimizeClearCommands['teme-themes'] ?? null)->toBe('teme:themes:clear');
});

it('refuses a theme that names a parent, saying Teme has none', function (string $key): void {
    $good = json_decode((string) file_get_contents(base_path('tests/Fixtures/themes/good/teme-theme.json')), true, 512, JSON_THROW_ON_ERROR);

    expect(app(ManifestValidator::class)->errors([...$good, $key => 'default'], base_path('tests/Fixtures/themes/good')))
        ->toContain('Teme has no parent or child themes: copy the theme you would build on, and change the copy.');
})->with(['parent', 'extends']);

it('keeps the default theme on Teme 2.0, whose 1.x plugin kit meets its requires.teme (issue 1183)', function (): void {
    // No cached verdict, so the manifest is read and checked against this version.
    config(['teme.theme_paths' => [], 'teme.version' => '2.0.0', 'teme.theme_cache' => sys_get_temp_dir().'/teme-themes-none-'.getmypid().'.php']);
    app()->forgetInstance(ThemeRegistry::class);

    expect(TemeVersion::kit())->toStartWith('1.')
        ->and(app(ThemeRegistry::class)->find('default')?->errors)->toBe([]);
});

it('finds a relative theme_paths entry when the working directory is public/', function (): void {
    $cwd = getcwd();
    config(['teme.theme_paths' => ['tests/Fixtures/themes/good'], 'teme.theme_cache' => '']);
    app()->forgetInstance(ThemeRegistry::class);
    chdir(base_path('public'));

    try {
        $good = app(ThemeRegistry::class)->find('good');

        expect($good)->not->toBeNull()
            ->and($good->usable())->toBeTrue()
            ->and($good->path)->toBe(realpath(base_path('tests/Fixtures/themes/good')));
    } finally {
        chdir($cwd ?: base_path());
    }
});

it('refuses a theme code that could share another theme’s regions (issue 81)', function (string $code, bool $refused): void {
    $good = json_decode((string) file_get_contents(base_path('tests/Fixtures/themes/good/teme-theme.json')), true, 512, JSON_THROW_ON_ERROR);
    $errors = implode("\n", app(ManifestValidator::class)->errors([...$good, 'code' => $code], base_path('tests/Fixtures/themes/good')));

    expect(str_contains($errors, 'The theme code must be'))->toBe($refused);
})->with([
    'two hyphens' => ['a--b', true],
    'a last hyphen' => ['a-', true],
    'one letter' => ['a', true],
    'over 40' => [str_repeat('a', 41), true],
    'single hyphens' => ['my-own-theme', false],
    'two letters' => ['ab', false],
    '40' => [str_repeat('a', 40), false],
]);

it('loads a folder theme’s own view composers from its composer.json, and breaks only that theme when one can’t be read (issue 1218)', function (): void {
    $code = 'folder'.bin2hex(random_bytes(4));
    $namespace = 'Folder'.ucfirst($code);
    $path = sys_get_temp_dir().'/'.$code;
    mkdir($path.'/composers', recursive: true);
    $good = json_decode((string) file_get_contents(base_path('tests/Fixtures/themes/good/teme-theme.json')), true, 512, JSON_THROW_ON_ERROR);
    $manifest = ['manifest' => 1, 'code' => $code, 'name' => 'Folder', 'version' => '1.0.0', 'description' => 'A theme in a folder.', 'requires' => $good['requires'], 'composers' => ["{$namespace}\\Greets"]];
    file_put_contents($path.'/teme-theme.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($path.'/composer.json', json_encode(['autoload' => ['psr-4' => ["{$namespace}\\" => 'composers/']]], JSON_THROW_ON_ERROR));
    $source = (string) file_get_contents(base_path('tests/Fixtures/themes/good/composers/Greets.php'));
    file_put_contents($path.'/composers/Greets.php', str_replace('namespace Tests\Fixtures\Themes\Good;', "namespace {$namespace};", $source));
    file_put_contents($path.'/composers/Torn.php', "<?php namespace {$namespace}; final class Torn {");
    config(['teme.theme_paths' => [$path, base_path('tests/Fixtures/themes/good')]]);

    try {
        $errors = implode("\n", app(ThemeRegistry::class)->find($code)->errors);
        expect($errors)->not->toContain('Greets');

        file_put_contents($path.'/teme-theme.json', json_encode([...$manifest, 'composers' => ["{$namespace}\\Torn"]], JSON_THROW_ON_ERROR));
        app(ThemeRegistry::class)->flush();

        expect(app(ThemeRegistry::class)->find($code)->usable())->toBeFalse()
            ->and(implode("\n", app(ThemeRegistry::class)->find($code)->errors))->toContain('Unclosed')
            ->and(app(ThemeRegistry::class)->find('good')->usable())->toBeTrue();
    } finally {
        File::deleteDirectory($path);
    }
});

it('asks whether a cached theme works with this Teme as it is read, not as it was cached (issue 92)', function (): void {
    $cache = sys_get_temp_dir().'/teme-themes-'.getmypid().'-'.uniqid().'.php';
    $entry = fn (string $requires): string => '<?php return '.var_export(['default' => [
        'code' => 'default', 'path' => base_path('themes/default'),
        'manifest' => ['code' => 'default', 'name' => 'Default', 'requires' => ['teme' => $requires]], 'errors' => [],
    ]], true).';';
    config(['teme.theme_paths' => [], 'teme.theme_cache' => $cache]);

    try {
        file_put_contents($cache, $entry('>=99.0'));
        app()->forgetInstance(ThemeRegistry::class);

        expect(app(ThemeRegistry::class)->find('default')?->errors)->toHaveCount(1)
            ->and(app(ThemeRegistry::class)->find('default')?->errors[0])->toStartWith('The theme requires Teme >=99.0');

        // Cached by a build that didn't know its version, the verdict isn't kept.
        config(['teme.version' => '0.0.1']);
        app()->forgetInstance(ThemeRegistry::class);

        foreach (app(ThemeRegistry::class)->exportComposerThemes() as $theme) {
            expect(implode(' ', $theme['errors']))->not->toContain('requires Teme');
        }
    } finally {
        unlink($cache);
    }
});
