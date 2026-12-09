<?php

/**
 * Tests insertion groups: a plugin puts page insertions in a group in code, a
 * script or stylesheet declared for the group is linked once on a page that
 * draws any of them, and a theme switches it off by name.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Scripts\DeclaredScripts;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Themes\ManifestValidator;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Plugins\Grouped\Grouped;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../../Fixtures/plugins/grouped/src/Grouped.php';

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->enable = function (): void {
        // After the theme is active: the fixtures' Teme version would not suit a theme asking for ^0.1.
        PluginFixtures::use('grouped');
        $manifest = app(PluginRegistry::class)->all()['tests/grouped']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/grouped', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
        app(PluginLoader::class)->load();
    };
});

afterEach(function (): void {
    Grouped::$groups = ['top' => 'ads', 'bottom' => 'ads', 'odd' => 'Not A Valid Name'];
    PluginFixtures::forget();
});

it('links the script and stylesheet declared for a group once, however many of its insertions the page draws', function (): void {
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    ($this->enable)();

    $page = (string) addrGet('/')->assertOk()->getContent();

    expect($page)->toContain('data-test="grouped-top"')->toContain('data-test="grouped-bottom"')
        ->and(substr_count($page, 'data-teme-plugin-script="grouped:group:ads"'))->toBe(1)
        ->and(substr_count($page, '/_teme/plugins/grouped/dist/ads.css'))->toBe(1);
});

it('links nothing for a group none of whose insertions the page draws, and ignores a group named wrongly', function (): void {
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    Grouped::$groups = ['odd' => 'Not A Valid Name', 'plain' => 'ads', 'top' => 'ads'];
    ($this->enable)();

    // Only "plain" and "top" are in the group now; the page still draws them, so it is linked once.
    expect(substr_count((string) addrGet('/')->getContent(), 'data-teme-plugin-script="grouped:group:ads"'))->toBe(1);

    Grouped::$groups = ['odd' => 'Not A Valid Name', 'top' => 'Not A Valid Name'];

    expect((string) addrGet('/')->getContent())->not->toContain('data-teme-plugin-script="grouped:group:ads"');
});

it('lets a theme switch the group’s script and stylesheet off by naming code:group:name', function (): void {
    // A theme's folder is named for its code.
    $parent = sys_get_temp_dir().'/teme-groups-off-'.bin2hex(random_bytes(4));
    $folder = $parent.'/open';
    File::copyDirectory(base_path('tests/Fixtures/themes/open'), $folder);
    $manifest = json_decode((string) file_get_contents($folder.'/teme-theme.json'), true, flags: JSON_THROW_ON_ERROR);
    $manifest['plugin_scripts'] = ['off' => ['grouped:group:ads']];
    $manifest['plugin_styles'] = ['off' => ['grouped:group:ads']];
    file_put_contents($folder.'/teme-theme.json', json_encode($manifest, JSON_THROW_ON_ERROR));

    try {
        config(['teme.theme_paths' => [$folder]]);
        themeActivate('open');
        ($this->enable)();

        $page = (string) addrGet('/')->assertOk()->getContent();

        expect($page)->toContain('data-test="grouped-top"')
            ->not->toContain('data-teme-plugin-script="grouped:group:ads"')
            ->not->toContain('/_teme/plugins/grouped/dist/ads.css');
    } finally {
        File::deleteDirectory($parent);
    }
});

it('refuses a group output that isn’t a valid name, and a theme that names one wrongly', function (): void {
    expect(DeclaredScripts::errors(['scripts' => [['output' => 'group:Bad Name', 'file' => 'dist/a.js']]], null))
        ->toContain('A script’s output must be card:<id>, insertion:<id>, insertions or group:<name>.')
        ->and(DeclaredScripts::errors(['scripts' => [['output' => 'group:ads', 'file' => 'dist/a.js']]], null))->toBe([])
        ->and(app(ManifestValidator::class)->errors(['plugin_scripts' => ['off' => ['grouped:group:ads']]], base_path('tests/Fixtures/themes/open')))
        ->not->toContain('plugin_scripts.off must name each script as code:card:<id>, code:insertion:<id>, code:insertions or code:group:<name>.')
        ->and(app(ManifestValidator::class)->errors(['plugin_styles' => ['off' => ['grouped:group:Bad']]], base_path('tests/Fixtures/themes/open')))
        ->toContain('plugin_styles.off must name each stylesheet as code:card:<id>, code:insertion:<id>, code:insertions or code:group:<name>.');
});
