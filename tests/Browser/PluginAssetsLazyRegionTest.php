<?php

/**
 * Tests in a real browser that a plugin card in a region drawn only from a viewport width is styled once
 * the region loads, and that its script runs once, even when the same card is also in the page itself.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => [base_path('tests/Fixtures/themes/wide')]]);
    themeActivate('wide');
    app()->instance(Elevation::class, new OperatorElevation);

    // One application serves every request in the test's process: each one starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // The cardbox fixture, with its note card's stylesheet and a script that counts its runs.
    // The wide theme asks for an earlier Teme than the plugin fixtures' own, so the copy asks for both.
    $cardbox = json_decode((string) file_get_contents(PluginFixtures::path('cardbox').'/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR);
    $version = config('teme.version');
    PluginFixtures::use(PluginFixtures::copy('cardbox', [
        'requires' => ['teme' => '>=0.1'],
        'capabilities' => ['pages.insert', 'site.scripts'],
        'contributes' => [...$cardbox['contributes'], 'scripts' => [['output' => 'card:note', 'file' => 'dist/note.js']]],
    ], [], ['dist/note.js' => 'window.noteRuns = (window.noteRuns || 0) + 1;']));
    config(['teme.version' => $version]);
    $manifest = app(PluginRegistry::class)->all()['tests/cardbox']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $admin = User::factory()->create()->assignRole('administrator');
    $note = fn (string $body): array => ['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => ['body' => $body]]];

    foreach (['half-page' => 'Wide note', 'after-content' => 'Page note'] as $name => $body) {
        $region = regionCreate($admin, 'wide', $name);
        regionSave($region, $admin, [$note($body)]);
        listsPublish($region, $admin);
    }

    pageArticle($admin, 'A story');

    // The suite's first visit is its cold one: draw the page once here, so the browser's isn't.
    addrGet('/a-story/')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('styles a card in a region that waits for a width once it loads, and runs its script once', function (): void {
    $page = cmNavigate(visit('/a-story/')->resize(1440, 900), '/a-story/');
    cmWaitUntil($page, 'document.body.innerText.includes("Wide note")');
    cmWaitUntil($page, 'window.noteRuns === 1');

    $wide = 'document.querySelector("[data-region=\'half-page\'] .card-plugin-cardbox-note")';

    $page->assertScript('getComputedStyle('.$wide.').borderTopColor', 'rgb(204, 0, 0)')
        ->assertScript('window.noteRuns', 1)
        ->assertScript('document.querySelectorAll("script[data-teme-plugin-script=\'cardbox:card:note\']").length', 1)
        ->assertScript('document.querySelectorAll("link[data-teme-plugin-style=\'cardbox:card:note\']").length', 1)
        ->assertScript('document.querySelectorAll("template[data-teme-assets]").length', 0)
        ->assertNoConsoleLogs();
});
