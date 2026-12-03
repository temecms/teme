<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

// The consent dialog names the plugin's places, keeps its settings list collapsed, and never grows taller than the window.

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create()->assignRole('administrator');

    PluginFixtures::use('hub');
    $manifest = PluginFixtures::manifest('hub');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/hub', $manifest['version'], $manifest['capabilities'], $manifest['hosts'], [], null, settingHosts: ['hub.example.com']));
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('keeps the settings list collapsed, and the dialog inside the window, at 1280 by 720 and at 375 pixels', function (int $width, int $height): void {
    PluginRecord::query()->delete();
    app(PluginRecords::class)->changed();

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, $height), '/admin/plugins');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="plugin-hub"] [data-test="plugin-enable"]\') !== null');
    $page->click('[data-test="plugin-hub"] [data-test="plugin-enable"]');
    shellSettled($page, '[data-slot="dialog-content"]');

    // The settings list starts collapsed behind its trigger.
    $page->assertScript('document.querySelector(\'[data-test="consent-settings"]\') === null', true)
        ->assertScript('document.querySelector(\'[data-test="consent-dialog"]\').innerText.includes("Hub")', true);

    // No part of the dialog is taller than the window.
    $fits = 'Math.round(document.querySelector(\'[role="dialog"]\').getBoundingClientRect().height) <= window.innerHeight';
    $page->assertScript($fits, true);

    // Opening the settings keeps the dialog inside the window; its body scrolls within.
    $page->click('Show its settings');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="consent-settings"]\') !== null');
    $page->assertScript($fits, true)
        ->assertScript('Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth) === 0', true);

    cmNoJavaScriptErrors($page);
})->with([[1280, 720], [375, 667]]);
