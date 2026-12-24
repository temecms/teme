<?php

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/decorator/src/Decorator.php';

uses(RefreshDatabase::class);

/*
 * A plugin's own version of a whole screen (issue 1362, step 3): chosen in
 * Provider choices, left for one look or for good from the screen itself, and
 * Teme's own again by itself when it breaks.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('decorator');
    $manifest = app(PluginRegistry::class)->find('tests/decorator')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/decorator', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create()->assignRole('administrator');
    lifecycleDraft($this->admin, 'Harbour news');
    $this->chosen = fn (string $screen) => DB::table('plugin_slot_choices')->insert(['slot' => "screen.{$screen}", 'plugin' => 'tests/decorator', 'chosen_by' => $this->admin->id, 'chosen_at' => now()]);
});

afterEach(fn () => PluginFixtures::forget());

const BOARD = "document.querySelector('[data-test=\"decorator-board\"]') !== null";

it('asks before a plugin draws a screen, then draws it', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/plugins/slots');
    cmWaitUntil($page, 'document.body.innerText.includes("Provider choices")');
    expect(cmAxeViolations($page))->toBe([]);

    $page->click('[data-test="slot-screen.post"] [role="combobox"]')->click('[role="option"]:has-text("Decorator")');
    cmWaitUntil($page, 'document.body.innerText.includes("Let Decorator draw Posts?")');
    $page->screenshot(false, 'version-asked');
    expect(DB::table('plugin_slot_choices')->count())->toBe(0);

    $page->click('[data-test="use-version"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Saved.")');

    $page = cmNavigate($page, '/admin/posts');
    cmWaitUntil($page, BOARD);
    $page->assertSee('Story board')->assertSee('draws this screen.')->assertDontSee('Harbour news');
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(false, 'version-drawn');
});

it('goes back to Teme’s for one look, or for everyone', function (): void {
    ($this->chosen)('post');
    $page = cmNavigate(cmSignIn($this->admin)->resize(375, 800), '/admin/posts');
    cmWaitUntil($page, BOARD);
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->screenshot(false, 'version-375');

    $page->click('[data-test="screen-instead"]')->click('[role="menuitem"]:has-text("Just this once")');
    cmWaitUntil($page, 'document.body.innerText.includes("Harbour news")');
    $page->assertSee('You’re looking at Teme’s own screen, just this once.');
    expect(DB::table('plugin_slot_choices')->count())->toBe(1);

    $page->click('[data-test="screen-back"]');
    cmWaitUntil($page, BOARD);

    $page->click('[data-test="screen-instead"]')->click('[role="menuitem"]:has-text("For everyone, from now on")');
    cmWaitUntil($page, 'document.body.innerText.includes("Harbour news")');
    $page->assertMissing('[data-test="screen-back"]')->assertPathIs('/admin/posts');
    expect(DB::table('plugin_slot_choices')->count())->toBe(0);
});

it('shows Teme’s own screen by itself when the plugin’s breaks, and stops using it when asked', function (): void {
    typesDraft($this->admin, 'page', 'About us');
    ($this->chosen)('page');
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/pages');
    cmWaitUntil($page, 'document.body.innerText.includes("Decorator couldn’t show this screen, so this is Teme’s own.")');
    $page->assertSee('About us')->assertSee('Nothing was changed or lost.');
    expect(cmAxeViolations($page))->toBe([]);
    $page->screenshot(false, 'version-failed');

    $page->click('[data-test="screen-stop"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"screen-failed\"]') === null");
    $page->assertSee('About us');
    expect(DB::table('plugin_slot_choices')->count())->toBe(0);
});
