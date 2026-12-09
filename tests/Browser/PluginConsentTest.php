<?php

/**
 * Tests in a real browser that a plugin script marked with a kind of consent does not run while a consent
 * provider is enabled, runs once window.teme.consent.grant() grants its kind, and fires teme:consent.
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
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => [base_path('tests/Fixtures/themes/wide')]]);
    themeActivate('wide');
    app()->instance(Elevation::class, new OperatorElevation);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $cardbox = PluginFixtures::manifest('cardbox');
    // The wide theme asks for an earlier Teme than the plugin fixtures' own, so the copies ask for both.
    $version = config('teme.version');
    PluginFixtures::use(
        PluginFixtures::copy('cardbox', [
            'requires' => ['teme' => '>=0.1'],
            'capabilities' => ['pages.insert', 'site.scripts'],
            'contributes' => [...$cardbox['contributes'], 'scripts' => [['output' => 'card:note', 'file' => 'dist/note.js', 'consent' => 'statistics']]],
        ], [], ['dist/note.js' => 'window.noteRuns = (window.noteRuns || 0) + 1;']),
        PluginFixtures::copy('hello', ['requires' => ['teme' => '>=0.1'], 'capabilities' => ['site.consent', 'content.read'], 'contributes' => ['consent' => ['provider' => true]]]),
    );

    config(['teme.version' => $version]);

    foreach (['tests/hello', 'tests/cardbox'] as $name) {
        $manifest = app(PluginRegistry::class)->all()[$name]->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    }

    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $editor = User::factory()->create()->assignRole('editor');
    foreach (['after-content', 'half-page'] as $name) {
        $region = regionCreate($editor, 'wide', $name);
        regionSave($region, $editor, [['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => ['body' => 'Hi']]]]);
        listsPublish($region, $editor);
    }
    pageArticle($editor, 'A story');

    addrGet('/a-story/')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('holds a statistics script until the provider grants statistics, then runs it once', function (): void {
    $page = cmNavigate(visit('/a-story/'), '/a-story/');

    $page->assertScript('window.teme.consent.current().join()', 'necessary')
        ->assertScript('window.noteRuns === undefined', true)
        ->assertScript('document.querySelectorAll("script[type=\'text/plain\'][data-teme-consent=\'statistics\']").length', 1);

    $page->script('window.heard = 0; document.addEventListener("teme:consent", () => { window.heard += 1; }); window.teme.consent.grant(["marketing"]);');

    $page->assertScript('window.noteRuns === undefined', true)
        ->assertScript('window.heard', 1);

    $page->script('window.teme.consent.grant(["statistics"]); window.teme.consent.grant(["statistics"]);');
    cmWaitUntil($page, 'window.noteRuns === 1');

    $page->assertScript('window.noteRuns', 1)
        ->assertScript('window.heard', 2)
        ->assertScript('document.querySelectorAll("script[data-teme-consent]").length', 0)
        ->assertScript('window.teme.consent.current().includes("statistics")', true)
        ->assertNoConsoleLogs();
});

it('holds the script a region adds when it loads, and runs it once on a grant that comes after', function (): void {
    $page = cmNavigate(visit('/a-story/')->resize(1440, 900), '/a-story/');
    cmWaitUntil($page, 'document.querySelectorAll("[data-region] .card-plugin-cardbox-note").length === 2');

    $page->assertScript('window.noteRuns === undefined', true);

    $page->script('window.teme.consent.grant(["statistics"]);');
    cmWaitUntil($page, 'window.noteRuns === 1');

    $page->assertScript('window.noteRuns', 1)
        ->assertScript('document.querySelectorAll("script[data-teme-consent]").length', 0)
        ->assertNoConsoleLogs();
});
