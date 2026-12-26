<?php

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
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
use Tests\Fixtures\Plugins\Mapper\MapperArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/mapper/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * A page a plugin draws from Teme's ready-made parts (issues 1785, 1786 and
 * 1787): it changes after a button, stands in columns where there is room, and
 * asks before what can't be undone.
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
    MapperArea::reset();
    $this->admin = User::factory()->create()->assignRole('administrator');
    PluginFixtures::use('mapper');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapper', '1.0.0', ['jobs'], [], [], null));
    app(PluginLoader::class)->load();
    $this->sideways = fn (mixed $page): int => (int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)');
});

afterEach(function (): void {
    MapperArea::reset();
    PluginFixtures::forget();
});

it('shows what the plugin gives, and other parts after a button is pressed', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/mapper/map');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="nothing-yet"]\') !== null');

    $page->assertSee('Map your site')->click('button:has-text("How it works")')->assertSee('It never changes your articles.')
        ->click('button:has-text("Scan site")');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="side-by-side"]\') !== null && document.querySelector(\'[data-test="area-figures"]\') !== null && document.querySelector(\'[data-test="area-table"]\') !== null');

    $page->assertSee('Scanned. 148 articles read.')->assertSee('A week in Enugu')
        // Columns beside each other where there is room, one under another on a phone.
        ->assertScript('(() => { const [one, other] = document.querySelector(\'[data-part="side-by-side"] > div\').children; return Math.abs(one.getBoundingClientRect().top - other.getBoundingClientRect().top) < 2; })()', $width > 1000);
    expect(($this->sideways)($page))->toBe(0);
    cmNoAccessibilityIssues($page, 3);

    // It asks first, and No leaves it.
    $page->click('button:has-text("Forget it")')->assertSee('Forget the scan?')->click('[role="dialog"] button:has-text("Cancel")');
    cmWaitUntil($page, 'document.querySelector(\'[role="dialog"]\') === null');
    expect(MapperArea::$pressed)->toHaveCount(1);
    $page->click('button:has-text("Forget it")')->click('[role="dialog"] button:has-text("Forget it")');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="nothing-yet"]\') !== null');
    expect(MapperArea::$pressed[1])->toBe(['map', 'forget', 'all']);

    $page->assertNoJavaScriptErrors();
})->with([390, 1366]);

it('has tabs inside a page, and a button that opens another', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1366, 900), '/admin/plugin/mapper/explore');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="nothing-yet"]\') !== null');
    $page->click('main a:has-text("Go to Map")');
    cmWaitUntil($page, 'location.pathname === "/admin/plugin/mapper/map"');
    $page->click('button:has-text("Scan site")');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="side-by-side"]\') !== null');

    $page = cmNavigate($page, '/admin/plugin/mapper/explore');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="part-tabs"]\') !== null');
    $page->assertSee('64 links')->click('[role="tab"]:has-text("Nothing links to them")')->assertSee('Six ways with plantain')->assertDontSee('64 links');
});

it('asks, as it is turned on, to be in everyone’s menu, and takes no for an answer', function (): void {
    $this->artisan('teme:plugins:disable', ['name' => 'tests/mapper']);
    PluginRecord::query()->delete();
    app(PluginRecords::class)->changed();

    $page = cmNavigate(cmSignIn($this->admin)->resize(1366, 900), '/admin/plugins');
    shellSettled($page, '[data-test="plugin-enable"]');
    $page->click('[data-test="plugin-enable"]')
        ->assertSeeIn('[data-test="consent-menu"]', 'It asks to stand under Structure')
        ->assertAttribute('#consent-in-menu', 'aria-checked', 'true')
        ->click('#consent-in-menu')
        ->assertAttribute('#consent-in-menu', 'aria-checked', 'false');
});

it('says how long ago something was, shows code as code, and lists an action once for each choice', function (int $width): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/mapper/map');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="nothing-yet"]\') !== null');
    $page->click('button:has-text("Scan site")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="area-table"]\') !== null');

    $page->assertSeeIn('[data-test="area-table"] time', '3 hours ago')->assertSeeIn('[data-test="area-table"] code', '/old-market/')
        ->click('[aria-label="More actions for A week in Enugu"]')
        ->assertSee('Translate: Yoruba')->assertSee('Translate: Hausa')
        ->click('[data-action="translate:yo"]');
    // The job runs at once here, and is told which was chosen.
    $page->assertSee('Queued: Translate');
    expect(TrackedJob::query()->sole()->payload)->toEqual(['action' => 'translate', 'record' => '1', 'choice' => 'yo'])
        ->and(($this->sideways)($page))->toBe(0);
    $page->assertNoJavaScriptErrors();
})->with([390, 1366]);
