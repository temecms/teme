<?php

/**
 * The period menu, its keys, a custom range and the Compare switch on a
 * plugin's statistics (issue 891).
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
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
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
    PlacardArea::reset();
    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');

    // A page with figures beside a table that has a search box.
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $contributes['area']['pages'][] = [
        'id' => 'mixed',
        'label' => 'Mixed',
        'blocks' => [$contributes['area']['pages'][0]['blocks'][0], $contributes['area']['pages'][1]['blocks'][0]],
    ];
    PluginFixtures::use(PluginFixtures::copy('placard', ['contributes' => $contributes]));
    $manifest = PluginFixtures::manifest('placard');
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app()->forgetInstance(Elevation::class);
    app(PluginLoader::class)->load();

    DB::table('placard_ads')->insert([
        'name' => 'Summer sale',
        'status' => 'active',
        'impressions' => 40,
        'data' => json_encode(['location' => 'between_items']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('opens the periods in groups with their keys, and chooses one', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\') !== null');

    $page->click('#area-period');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-option"]\') !== null');

    $page->assertSee('Days')
        ->assertSee('Months and year')
        ->assertSee('Longer')
        ->assertSee('Custom range…')
        ->assertSee('Compare with before')
        ->assertDontSee('All time')
        ->assertAttribute('[data-test="area-period-option"][data-period="last_30_days"]', 'aria-current', 'true')
        ->assertAttribute('[data-test="area-period-option"][data-period="last_90_days"]', 'aria-keyshortcuts', 'Q');

    $page->click('[data-test="area-period-option"][data-period="this_month"]');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\')?.dataset.period === "this_month" && !document.body.innerText.includes("Loading the new period…")');

    $page->assertSee('This month');
    cmNoJavaScriptErrors($page);
});

it('changes the period when M is pressed, but not when m is typed in a search box', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard/mixed?period=last_7_days');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\')?.dataset.period === "last_7_days" && document.querySelector(\'[data-test="area-table-search"]\') !== null');

    $page->type('[data-test="area-table-search"]', 'm');
    // Long enough for a key to have started a visit, had it been taken.
    $page->script('() => new Promise((resolve) => setTimeout(resolve, 600))');
    cmWaitUntil($page, '!document.body.innerText.includes("Loading the new period…")');

    $page->assertScript('document.querySelector(\'#area-period\')?.dataset.period === "last_7_days"');

    // Out of the box, as a person clicks away from it.
    $page->script('() => document.activeElement?.blur()');
    $page->keys('[data-test="area-blocks"]', 'm');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\')?.dataset.period === "last_30_days" && document.querySelector(\'[data-test="area-period-range"]\')?.textContent?.includes("Compared with") === true');

    $page->assertScript('new URL(location.href).searchParams.get("period") === "last_30_days"')
        ->assertScript('document.querySelector(\'[data-test="area-period-menu"]\') === null');
    cmNoJavaScriptErrors($page);
});

it('refuses a custom range of more than two years in a plain sentence, and keeps the period', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard');
    cmWaitUntil($page, 'document.querySelector(\'#area-period\') !== null');

    $page->keys('[data-test="area-blocks"]', 'r');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-range-form"]\') !== null');

    $page->type('[data-test="area-period-from"]', '2020-01-01')
        ->type('[data-test="area-period-to"]', '2023-01-01')
        ->click('[data-test="area-period-apply"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-range-error"]\') !== null');

    $page->assertSee('Choose a range of two years or less.')
        ->assertScript('document.querySelector(\'#area-period\')?.dataset.period === "last_30_days"');
    cmNoJavaScriptErrors($page);
});

it('turns Compare off with C, drops the comparison, and keeps it after a reload', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1440, 900), '/admin/plugin/placard');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-range"]\')?.textContent?.includes("Compared with") === true');

    $page->keys('[data-test="area-blocks"]', 'c');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-range"]\')?.textContent?.includes("time zone") === true && !document.querySelector(\'[data-test="area-period-range"]\')?.textContent?.includes("Compared with")');

    expect($this->editor->refresh()->preferences[PluginAreaScreen::COMPARE] ?? null)->toBeFalse();

    $page = cmNavigate($page, '/admin/plugin/placard');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-period-range"]\')?.textContent?.includes("time zone") === true');

    $page->assertDontSee('Compared with');
    cmNoJavaScriptErrors($page);
});
