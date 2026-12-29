<?php

/**
 * Tests a plugin's own admin page's data and actions (issue 821): the props its
 * page reads, an action run through RunPluginPageAction after authorization, a
 * refused action that is contained, and a person without the page's permission
 * who writes nothing and reaches no plugin code.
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\Adminpage\Adminpage;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->stranger = User::factory()->create();
    app()->instance(Elevation::class, new OperatorElevation);

    $this->restart = function (): void {
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();
    };

    PluginFixtures::use(PluginFixtures::copy('adminpage'));
    $manifest = app(PluginRegistry::class)->all()['tests/adminpage']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adminpage', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
    ($this->restart)();

    Adminpage::$acts = 0;
});

afterEach(fn () => PluginFixtures::forget());

it('gives the page the props its plugin returns, as its data', function (): void {
    $this->actingAs($this->admin)
        ->get('/admin/plugin/adminpage/page/jobs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('plugins/own-page')
            ->where('data.count', 3)
            ->where('data.title', 'Jobs'));
});

it('runs an action through its operation and returns the plugin’s answer', function (): void {
    $this->actingAs($this->admin)
        ->postJson('/admin/plugin/adminpage/page/jobs/actions/retry', ['input' => ['id' => 7]])
        ->assertOk()
        ->assertJson(['accepted' => true, 'data' => ['id' => 7]]);

    expect(Adminpage::$acts)->toBe(1);
});

it('contains an action that throws, answering refused with a sentence', function (): void {
    $this->actingAs($this->admin)
        ->postJson('/admin/plugin/adminpage/page/jobs/actions/boom', ['input' => []])
        ->assertOk()
        ->assertJson(['accepted' => false, 'reason' => 'This action couldn’t run. Try again.']);

    // What it had changed before it threw is undone, so trying again does nothing twice (issue 1497).
    expect(Adminpage::$acts)->toBe(1)
        ->and(DB::table('settings')->where('group_key', 'plugin.adminpage')->exists())->toBeFalse();
});

it('refuses a person without the page’s permission, and the plugin is never called', function (): void {
    $this->actingAs($this->stranger)
        ->postJson('/admin/plugin/adminpage/page/jobs/actions/retry', ['input' => ['id' => 1]])
        ->assertForbidden();

    $this->actingAs($this->stranger)
        ->get('/admin/plugin/adminpage/page/jobs')
        ->assertForbidden();

    expect(Adminpage::$acts)->toBe(0);
});

it('answers 404 for an action on a page the plugin does not declare', function (): void {
    $this->actingAs($this->admin)
        ->postJson('/admin/plugin/adminpage/page/missing/actions/retry', ['input' => []])
        ->assertNotFound();

    expect(Adminpage::$acts)->toBe(0);
});
