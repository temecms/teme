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
use Teme\Contracts\Settings\SettingChoice;
use Tests\Fixtures\Plugins\Mapmaker\Mapmaker;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__).'/Fixtures/plugins/mapmaker/src/Mapmaker.php';

uses(RefreshDatabase::class);

/*
 * A switches setting (issue 585): one switch a choice the plugin gives when
 * the page opens, a choice it can't change greyed with its reason, and the
 * whole setting greyed while the switch above it is off.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    Mapmaker::reset();
    PluginFixtures::use('mapmaker');
    app()->instance(Elevation::class, new OperatorElevation);
    $manifest = app(PluginRegistry::class)->find('tests/mapmaker')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapmaker', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    app()->forgetInstance(Elevation::class);

    Mapmaker::$switches = fn (string $key): array => $key === 'parts' ? [
        new SettingChoice('items-post', 'Posts', note: '12'),
        new SettingChoice('terms-tag', 'Tags'),
        new SettingChoice('items-page', 'Pages', unavailable: 'Hidden from search in Settings › Search and social'),
    ] : [];

    // What the switches setting holds now, as the database has it.
    $this->parts = fn (): ?string => DB::table('settings')->where('group_key', 'plugin.mapmaker')->value(DB::raw("overrides->>'parts'"));

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get('/admin/settings/plugin.mapmaker')->assertOk();
});

afterEach(function (): void {
    Mapmaker::reset();
    PluginFixtures::forget();
});

it('draws a switch for each choice, greys the one it can’t change with its reason, and the whole setting while the sitemap is off, with no accessibility issue', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin), '/admin/settings/plugin.mapmaker')
        ->assertSee('What it lists')
        ->assertSee('Posts')
        ->assertSee('12')
        ->assertSee('Tags')
        ->assertSee('Hidden from search in Settings › Search and social');

    $states = fn (): array => cmScriptArray($page, <<<'JS'
        () => [...document.querySelectorAll('#field-parts [role="switch"]')].map((one) => one.getAttribute('aria-checked') + ' ' + (one.matches(':disabled') ? 'greyed' : 'open'))
        JS, 'switches');

    expect($states())->toBe(['true open', 'true open', 'false greyed'])
        ->and(cmAxeViolations($page))->toBe([]);

    $page->click('#field-listed');
    cmWaitUntil($page, "document.querySelector('[data-test=\"setting-greyed\"]') !== null");

    expect($states())->toBe(['true greyed', 'true greyed', 'false greyed'])
        ->and(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);

it('saves the switches turned off', function (): void {
    $page = cmNavigate(cmSignIn($this->admin), '/admin/settings/plugin.mapmaker')
        ->click('#field-parts-1')
        ->click('[data-test="settings-save"]');
    cmWaitUntil($page, "document.querySelector('[data-sonner-toast]') !== null");

    for ($tries = 0; $tries < 100 && ($this->parts)() === null; $tries++) {
        usleep(100_000);
    }

    expect(json_decode((string) ($this->parts)(), true))->toBe(['terms-tag']);
});
