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
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * A plugin's shortcuts on its own page, and a person's pins of plugins in
 * their menu (issue 1758). The fixture is Workbench, which has settings,
 * given one link to another site.
 */

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $contributes = PluginFixtures::manifest('workbench')['contributes'];
    $contributes['admin'] = [['surface' => 'tools', 'id' => 'service', 'label' => 'Service status', 'description' => 'Whether the service runs.', 'icon' => 'external-link', 'to' => 'https://status.example/']];
    PluginFixtures::use(PluginFixtures::copy('workbench', ['contributes' => $contributes]));
    $manifest = app(PluginRegistry::class)->find('tests/workbench')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/workbench', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // Warm the screens before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'workbench']))->assertOk();
    $this->actingAs($this->admin)->get(route('plugins.area.shortcuts', ['code' => 'workbench']))->assertOk();
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('opens a shortcut to another site in a new tab and tells screen readers so', function (): void {
    $page = cmNavigate(cmSignIn($this->admin), '/admin/plugin/workbench/_shortcuts');
    cmWaitUntil($page, "document.querySelector('[data-test=\"shortcut-plugin.workbench.service\"] a') !== null");

    $link = $page->script(<<<'JS'
        () => {
            const link = document.querySelector('[data-test="shortcut-plugin.workbench.service"] a');

            return {
                secure: link.getAttribute('href').startsWith('https://'),
                target: link.getAttribute('target'),
                rel: link.getAttribute('rel'),
                hidden: Array.from(link.querySelectorAll('.sr-only')).map((span) => span.textContent),
            };
        }
        JS);

    expect($link)->toBe(['secure' => true, 'target' => '_blank', 'rel' => 'noopener noreferrer', 'hidden' => ['(opens in a new tab)']])
        ->and(cmAxeViolations($page))->toBe([]);
});

it('pins a plugin at the top of the menu, moves it under Plugins, and takes it out again', function (): void {
    $pin = '[data-test="nav-plugin.workbench"]';
    $groups = '() => [...document.querySelectorAll(\'nav[aria-label="Main"] button[aria-expanded] span\')].map((label) => label.textContent.trim())';
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-test="pin-plugin"]');

    // Nothing pinned, no Pinned heading: the plugin is Plugins'.
    $page->assertSeeIn('[data-test="pin-plugin"]', 'Pin to menu')
        ->assertNotPresent($pin)
        ->assertAttribute('[data-test="nav-plugins"]', 'aria-current', 'page');
    expect($page->script($groups))->toBe(['Content', 'Structure', 'Manage']);

    $page->click('[data-test="pin-plugin"]')->click('[data-test="pin-top"]');
    cmWaitUntil($page, "document.querySelector('{$pin}') !== null");
    expect($page->script($groups))->toBe(['Pinned', 'Content', 'Structure', 'Manage']);
    $page->assertAttribute($pin, 'aria-current', 'page')
        ->assertNotPresent('[data-test="nav-plugins"][aria-current]')
        ->assertSeeIn('[data-test="pin-plugin"]', 'Pinned');
    expect($this->admin->refresh()->preferences['nav.pinned'] ?? null)->toBe(['plugin.workbench']);

    $page->click('[data-test="pin-plugin"]')->click('[data-test="pin-under"]');
    cmWaitUntil($page, "document.querySelector('[data-sidebar=\"menu-sub\"] {$pin}') !== null");
    // Never in both.
    expect($page->script($groups))->toBe(['Content', 'Structure', 'Manage'])
        ->and($page->script("() => document.querySelectorAll('{$pin}').length"))->toBe(1);
    cmNoAccessibilityIssues($page, 3);

    // It stays there on a page that starts no plugin.
    $page = cmNavigate($page, '/admin/plugins');
    cmWaitUntil($page, "document.querySelector('[data-sidebar=\"menu-sub\"] {$pin}') !== null");

    $page = cmNavigate($page, '/admin/plugin/workbench/settings');
    shellSettled($page, '[data-test="pin-plugin"]');
    $page->click('[data-test="pin-plugin"]')->click('[data-test="pin-out"]');
    cmWaitUntil($page, "document.querySelector('{$pin}') === null");
    expect($this->admin->refresh()->preferences)->toMatchArray(['nav.pinned' => [], 'nav.pinned_under' => []]);
});
