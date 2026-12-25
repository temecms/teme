<?php

/**
 * The Uninstall dialog on Manage › Plugins: greyed for an enabled plugin,
 * listing what goes for a disabled one, asking the password in place, and
 * naming what stops it when something still uses the plugin.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->forgetInstance(Elevation::class);
    PluginFixtures::use('tables');
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    $this->settled = 'document.querySelector(\'[role="dialog"]\') !== null && document.querySelector(\'[role="dialog"]\').getAnimations().every((a) => a.playState !== "running")';

    $this->enabled = function (): void {
        app()->instance(Elevation::class, new OperatorElevation);
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/tables', '1.0.0', ['content.read'], [], ['ContentPublished'], null));
        app()->forgetInstance(Elevation::class);
    };
    $this->disabled = function (): void {
        ($this->enabled)();
        app()->instance(Elevation::class, new OperatorElevation);
        app(DisablePlugin::class)->execute(new DisablePluginInput('tests/tables', null));
        app()->forgetInstance(Elevation::class);
    };

    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('uninstalls a plugin that is on in one go, turning it off first', function (): void {
    ($this->enabled)();
    $page = cmSignIn($this->admin)->navigate('/admin/plugins');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-tables\"]') !== null");

    $page->click('[data-test="plugin-tables"] [data-test="plugin-menu"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-uninstall\"]') !== null");
    $page->click('[data-test="plugin-uninstall"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"uninstall-groups\"]') !== null");
    $page->click('[data-test="uninstall-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"fresh-password-input\"]') !== null");
    expect(PluginRecord::query()->where('name', 'tests/tables')->value('state'))->toBe('enabled');

    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"uninstall-dialog\"]') === null");
    expect(PluginRecord::query()->count())->toBe(0);
});

it('lists what goes, asks the password in place and says it is uninstalled', function (): void {
    ($this->disabled)();
    $page = cmSignIn($this->admin)->navigate('/admin/plugins');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-tables\"]') !== null");

    $page->click('[data-test="plugin-tables"] [data-test="plugin-menu"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-uninstall\"]') !== null");
    $page->click('[data-test="plugin-uninstall"]');
    cmWaitUntil($page, $this->settled);
    cmWaitUntil($page, "document.querySelector('[data-test=\"uninstall-groups\"]') !== null");

    $page->assertScript("document.querySelector('[data-test=\"uninstall-dialog\"] h2')?.textContent === 'Uninstall Tables?'")
        ->assertScript("document.querySelector('[data-test=\"uninstall-groups\"]').innerText.includes('tables_links')")
        ->assertScript("document.querySelector('[data-test=\"uninstall-stays\"]').innerText.includes('What stays and why')");

    $page->click('[data-test="uninstall-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"fresh-password-input\"]') !== null");
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"uninstall-dialog\"]') === null");

    $page->assertScript("document.querySelector('[data-test=\"plugin-tables\"] [data-test=\"plugin-state\"]').innerText === 'Uninstalled'");

    expect(PluginRecord::query()->count())->toBe(0)
        ->and(Schema::hasTable('tables_links'))->toBeFalse();
});
