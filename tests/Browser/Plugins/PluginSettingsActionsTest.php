<?php

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Workbench\Workbench;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/workbench/src/*.php') ?: [] as $file) {
    require_once $file;
}

// The buttons of a plugin with no pages of its own: its settings page is the only place they can be.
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
    Workbench::reset();
    Queue::fake();
    $this->admin = User::factory()->create()->assignRole('administrator');

    PluginFixtures::use('workbench');
    $manifest = PluginFixtures::manifest('workbench');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/workbench', $manifest['version'], $manifest['capabilities'], [], [], (string) $this->admin->id));
    app(PluginLoader::class)->load();

    $this->settings = '/admin/plugin/workbench/settings';
    $this->actingAs($this->admin)->get($this->settings)->assertOk();
});

afterEach(function (): void {
    Workbench::reset();
    PluginFixtures::forget();
});

it('shows a plugin’s action buttons on its settings page, and runs one once it is confirmed (issue 1901)', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), $this->settings);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="plugin-action-test-ping"]\') !== null');
    expect(cmAxeViolations($page))->toBe([]);

    $page->click('[data-test="plugin-action-wipe-counts"]');
    $page->click('[role="alertdialog"] button:text-is("Delete counts"), [role="dialog"] button:text-is("Delete counts")');
    cmWaitUntil($page, 'document.body.innerText.includes("Delete all counts queued")');

    expect(TrackedJob::query()->count())->toBe(1);
    cmNoJavaScriptErrors($page);
});
