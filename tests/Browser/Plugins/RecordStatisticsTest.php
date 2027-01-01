<?php

/**
 * A record's Details and Statistics tabs (issue 892): what was typed stays
 * while the person looks at the record's statistics and changes the period.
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
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Tally\TallyArea;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/tally/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    TallyArea::reset();
    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');

    PluginFixtures::use('tally');
    $manifest = PluginFixtures::manifest('tally');
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/tally', $manifest['version'], [], [], [], null));
    app()->forgetInstance(Elevation::class);
    app(PluginLoader::class)->load();
});

afterEach(function (): void {
    TallyArea::reset();
    PluginFixtures::forget();
});

it('keeps what was typed while Statistics shows and the period changes, and Save still works', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/tally/records/link/2');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-form"]\') !== null && document.querySelector(\'[data-test="record-tabs"]\') !== null');

    $page->type('#field-values-name', 'Autumn sale, extended');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="save-bar"]\')?.hidden === false');

    $page->click('[data-test="record-tab-statistics"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-statistics"]\') !== null && document.body.innerText.includes("Visits by day")');

    $page->assertScript('document.querySelector(\'[data-test="save-bar"]\')?.offsetParent === null')
        ->assertSee('7');

    $page->click('#area-period');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-option"]\') !== null');
    $page->click('[data-test="area-period-option"][data-period="last_7_days"]');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\')?.dataset.period === "last_7_days" && !document.body.innerText.includes("Loading the new period…")');

    $page->click('[data-test="record-tab-details"]');
    cmWaitUntil($page, 'document.querySelector(\'#field-values-name\')?.offsetParent !== null');

    $page->assertValue('#field-values-name', 'Autumn sale, extended')
        ->assertScript('document.querySelector(\'[data-test="save-bar"]\')?.hidden === false');

    $page->click('[data-test="save-bar-save"]');
    cmWaitUntil($page, 'document.body.innerText.includes(" saved.")');

    expect(TallyArea::$links['2']['name'] ?? null)->toBe('Autumn sale, extended');
    cmNoJavaScriptErrors($page);
});

it('opens the Statistics tab from the address, and shows no tabs on a new record', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/tally/records/link/1?tab=statistics');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-statistics"]\') !== null');

    $page->assertAttribute('[data-test="record-tab-statistics"]', 'data-state', 'active');

    $page = cmNavigate($page, '/admin/plugin/tally/records/link/new');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-form"]\') !== null');

    $page->assertNotPresent('[data-test="record-tabs"]');
    cmNoJavaScriptErrors($page);
});

it('reads a record\'s statistics once when the page opens on its Statistics tab', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/tally/records/link/1?tab=statistics');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-figures"]\') !== null && document.querySelector(\'[data-test="area-chart"]\') !== null');
    $page->waitForEvent('networkidle');

    $asked = collect(TallyArea::$calls)->pluck(0)->countBy();

    expect($asked->get('recordFigures'))->toBe(1)
        ->and($asked->get('recordChart'))->toBe(1);
    cmNoJavaScriptErrors($page);
});
