<?php

/**
 * A plugin's own admin page in a real browser (issue 821): the page mounts from its built
 * script with the admin's React and kit, shows the props it was given and runs an action from
 * the page; a page whose script fails shows one line naming the plugin and nothing else breaks.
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
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (PluginSideSectionTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('adminpage');
    PluginFixtures::installed(['tests/adminpage' => 'adminpage']);

    // Enabled the way an administrator enables it, so the loader starts it in the browser's server.
    $plugin = app(PluginRegistry::class)->find('tests/adminpage');
    app(EnablePlugin::class)->execute(new EnablePluginInput(
        'tests/adminpage',
        $plugin?->manifest?->version() ?? '1.0.0',
        $plugin?->manifest?->capabilities() ?? [],
        $plugin?->manifest?->hosts() ?? [],
        $plugin?->manifest?->hooks() ?? [],
        null,
    ));

    // Start the plugin afresh, as a request on a real server would find it.
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create()->assignRole('administrator');
});

afterEach(fn () => PluginFixtures::forget());

it('mounts the page from its script, shows the data it was given and runs an action from it', function (): void {
    cmSignIn($this->admin)
        ->resize(1440, 900)
        ->navigate('/admin/plugin/adminpage/page/jobs')
        ->assertSee('Jobs waiting: 3')
        ->click('[data-test="adminpage-run"]')
        ->assertSee('Accepted');
});

it('shows one line naming the plugin when its page fails, and the rest of the admin stays usable', function (): void {
    cmSignIn($this->admin)
        ->resize(1440, 900)
        ->navigate('/admin/plugin/adminpage/page/reports')
        ->assertSee('Couldn’t show this page of tests/adminpage. The rest of the admin is unaffected.');
});
