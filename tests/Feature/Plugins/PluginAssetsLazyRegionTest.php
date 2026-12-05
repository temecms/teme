<?php

/**
 * Tests that a region drawn only from a viewport width carries, in its fragment, the stylesheet and
 * script links of the plugin outputs it drew, and none when the theme switches them off, without
 * site.scripts, while the plugin is disabled, or when it drew no plugin output.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => [base_path('tests/Fixtures/themes/wide')]]);
    themeActivate('wide');
    $this->admin = User::factory()->create()->assignRole('administrator');
    app()->instance(Elevation::class, new OperatorElevation);
    $this->themes = null;

    // The cardbox fixture, with a stylesheet and a built script for its note card.
    $this->enable = function (array $capabilities = ['pages.insert', 'site.scripts'], array $extra = []): void {
        $cardbox = json_decode((string) file_get_contents(PluginFixtures::path('cardbox').'/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR);
        $contributes = [...$cardbox['contributes'], ...(in_array('site.scripts', $capabilities, true) ? ['scripts' => [['output' => 'card:note', 'file' => 'dist/note.js']]] : []), ...$extra];

        PluginFixtures::use(PluginFixtures::copy('cardbox', ['capabilities' => $capabilities, 'contributes' => $contributes], [], [
            'dist/note.js' => 'document.documentElement.dataset.note = "1";',
        ]));
        $manifest = app(PluginRegistry::class)->all()['tests/cardbox']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();
    };

    // Publishes the half-page region, which waits for a width, with these nodes.
    $this->place = function (array $nodes, string $name = 'half-page'): void {
        $region = regionCreate($this->admin, 'wide', $name);
        regionSave($region, $this->admin, $nodes);
        listsPublish($region, $this->admin);
    };
    $this->note = fn (): array => ['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => ['body' => 'Hi']]];
    $this->fragment = fn (): string => (string) addrGet('/_teme/region?name=half-page&lang=en')->assertOk()->getContent();
});

afterEach(function (): void {
    PluginFixtures::forget();

    if ($this->themes !== null) {
        File::deleteDirectory($this->themes);
    }
});

it('carries the stylesheet and script of a plugin card it drew, in a template core’s script reads', function (): void {
    ($this->enable)();
    ($this->place)([($this->note)()]);

    $html = ($this->fragment)();

    expect($html)->toContain('data-test="note"')
        ->toMatch('#<template data-teme-assets><link rel="stylesheet" href="[^"]*/_teme/plugins/cardbox/dist/note\.css\?v=[0-9a-f]+" data-teme-plugin-style="cardbox:card:note">#')
        ->toMatch('#<script type="module" src="[^"]*/_teme/plugin-scripts/cardbox/dist/note\.js\?v=[0-9a-f]+" data-teme-plugin-script="cardbox:card:note"></script></template>#')
        ->and(substr_count($html, 'data-teme-assets'))->toBe(1);
});

it('leaves the script of a card only that region draws to the region, and links its stylesheet in the page', function (): void {
    ($this->enable)();
    ($this->place)([($this->note)()]);
    pageArticle($this->admin, 'A story');

    expect((string) addrGet('/a-story/')->assertOk()->getContent())
        ->toContain('data-teme-plugin-style="cardbox:card:note"')
        ->not->toContain('data-teme-plugin-script="cardbox:card:note"');
});

it('links the script in the page when the page itself draws the same card too', function (): void {
    ($this->enable)();
    ($this->place)([($this->note)()]);
    ($this->place)([($this->note)()], 'after-content');
    pageArticle($this->admin, 'A story');

    expect(substr_count((string) addrGet('/a-story/')->assertOk()->getContent(), 'data-teme-plugin-script="cardbox:card:note"'))->toBe(1);
});

it('lets the agreed csp origin of a script the region will add into the page’s policy', function (): void {
    config(['teme.public_csp' => 'enforce']);
    ($this->enable)(['pages.insert', 'site.scripts'], ['csp' => ['connect' => ['api.example.test']]]);
    ($this->place)([($this->note)()]);
    pageArticle($this->admin, 'A story');

    expect(addrGet('/a-story/')->assertOk()->headers->get('Content-Security-Policy'))->toMatch('/connect-src[^;]*https:\/\/api\.example\.test/');
});

it('carries no script for a plugin without site.scripts, its stylesheet still', function (): void {
    ($this->enable)(['pages.insert']);
    ($this->place)([($this->note)()]);

    expect(($this->fragment)())->toContain('data-teme-plugin-style="cardbox:card:note"')
        ->not->toContain('data-teme-plugin-script');
});

it('carries neither when the theme switches them off', function (): void {
    $this->themes = sys_get_temp_dir().'/teme-lazy-assets-'.getmypid().'-'.uniqid();
    File::copyDirectory(base_path('tests/Fixtures/themes/wide'), $this->themes.'/wide');
    $manifest = json_decode((string) file_get_contents($this->themes.'/wide/teme-theme.json'), true, flags: JSON_THROW_ON_ERROR);
    $manifest['plugin_styles'] = ['off' => ['cardbox:card:note']];
    $manifest['plugin_scripts'] = ['off' => ['cardbox:card:note']];
    file_put_contents($this->themes.'/wide/teme-theme.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    config(['teme.theme_paths' => [$this->themes.'/wide']]);
    themeActivate('wide');
    ($this->enable)();
    ($this->place)([($this->note)()]);

    expect(($this->fragment)())->toContain('data-test="note"')
        ->not->toContain('data-teme-assets')
        ->not->toContain('data-teme-plugin-style')
        ->not->toContain('data-teme-plugin-script');
});

it('carries none once the plugin is disabled', function (): void {
    ($this->enable)();
    ($this->place)([($this->note)(), ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Still here']]]]);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/cardbox', null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    expect(($this->fragment)())->toContain('Still here')
        ->not->toContain('data-teme-assets');
});

it('carries none when it drew no plugin output', function (): void {
    ($this->enable)();
    ($this->place)([['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Only words']]]]);

    expect(($this->fragment)())->toContain('Only words')
        ->not->toContain('data-teme-assets');
});
