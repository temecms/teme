<?php

declare(strict_types=1);

use App\Domain\Cache\Jobs\DrawSitePages;
use App\Domain\Jobs\JobKinds;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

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

    // The page cache on, in a folder of this test's own; the site's address is left as it is, so the browser stays on its server.
    $this->folder = sys_get_temp_dir().'/teme-tools-browser-'.getmypid().'-'.uniqid();
    config(['page_cache.enabled' => true, 'page_cache.driver' => 'file', 'page_cache.stores.file.path' => $this->folder]);

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // Warm the screens before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('tools.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('tools.page-cache.show'))->assertOk();
});

afterEach(fn () => (new Filesystem)->deleteDirectory($this->folder));

it('passes axe on Tools and Tools › Page cache, every target 24 pixels or more, in the light and dark schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)
        ->navigate('/admin/tools')
        ->assertSee('Look after the site');
    cmNoAccessibilityIssues($page, 3);

    $hub = cmSmallTargets($page);

    $page->click('[data-test="tool-page-cache"]')
        ->assertSee('You rarely need to clear it.')
        ->assertSee('Files on this server');
    cmNoAccessibilityIssues($page, 3);

    $screen = cmSmallTargets($page);

    expect($hub['small'])->toBe([])
        ->and($hub['checked'])->toBeGreaterThan(0)
        ->and($screen['small'])->toBe([])
        ->and($screen['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('clears the page cache from its screen, and then says who cleared it', function (): void {
    cmSignIn($this->admin)
        ->navigate('/admin/tools/page-cache')
        ->assertSee('Never')
        ->click('[data-test="page-cache-clear"]')
        ->assertSee('Page cache cleared. Each page is drawn afresh on its next visit.')
        ->assertSee('by Ada Admin');

    expect(DB::table('security_events')->where('type', 'page_cache.cleared')->count())->toBe(1);
});

it('clears one address, says so under the box when it can’t, and starts warming', function (): void {
    Queue::fake();
    $page = cmSignIn($this->admin)->navigate('/admin/tools/page-cache');
    $figure = "document.querySelector('[data-test=\"figure-stored\"] dd').textContent";
    $page->assertScript($figure, '0')
        ->fill('#page-cache-address', 'harbour')
        ->click('[data-test="page-cache-clear-one"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"page-cache-address-error\"]')?.textContent.includes('Type an address on this site, starting with /.') === true && document.activeElement.id === 'page-cache-address'");

    $page->fill('#page-cache-address', '/harbour-news/')->click('[data-test="page-cache-clear-one"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Teme had no saved copy of /harbour-news/.")');
    $page->assertScript("document.querySelector('#page-cache-address').value", '');

    $page->click('[data-test="page-cache-warm"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"page-cache-warming\"]')?.innerText.includes('Drawing pages: 0 of') === true");
    Queue::assertPushed(DrawSitePages::class, 1);
});

it('shows how far warming has got, with its buttons off meanwhile, and fits a phone', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    DB::table('tracked_jobs')->insert(['id' => strtolower((string) Str::ulid()), 'kind' => 'page-cache.warm', 'label' => 'Warm the page cache', 'starter' => 'person', 'started_by' => $this->admin->id, 'state' => 'running', 'total' => 400, 'done' => 120, 'created_at' => now(), 'updated_at' => now()]);

    $page = cmSignIn($this->admin)->resize(375, 812)->navigate('/admin/tools/page-cache');
    cmWaitUntil($page, "document.querySelector('[data-test=\"page-cache-warming\"]')?.innerText.includes('Drawing pages: 120 of 400.') === true");
    $page->assertScript("[...document.querySelectorAll('[data-test=\"page-cache-warm\"], [data-test=\"page-cache-warm-head\"]')].map((button) => button.disabled).join()", 'true,true')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);

    // Ended elsewhere, the screen finds out by itself.
    DB::table('tracked_jobs')->update(['state' => 'finished', 'done' => 400, 'ended_at' => now()]);
    cmWaitUntil($page, "document.querySelector('[data-test=\"page-cache-warming\"]') === null && document.querySelector('[data-test=\"page-cache-warm\"]').disabled === false");
})->with(['light', 'dark']);

it('keeps Tools hub, Redirects search and panel titles at 1440', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools');
    $page->resize(1440, 900)
        ->assertSee('Look after the site');

    $page->navigate('/admin/tools/redirects');
    // Waits for the search field's magnifier, which fails the test if it never draws (issue 1142).
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="search-field"] svg\') !== null');

    $page->navigate('/admin/tools/page-cache');
    $page->assertSee('Now');
    // Each of its panels has its own heading.
    $page->navigate('/admin/tools/updates');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-card"]\') !== null');
    $page->assertScript("[...document.querySelectorAll('main [data-slot=\"panel\"]')].every((panel) => (panel.querySelector('h2')?.textContent.trim() ?? '') !== '')", true);
});

it('puts what needs someone first, says how each tool is doing, and clears the cache from its row', function (): void {
    DB::table('tracked_jobs')->insert(['id' => strtolower((string) Str::ulid()), 'kind' => array_key_first(app(JobKinds::class)->all()), 'label' => 'Resize pictures', 'starter' => 'person', 'state' => 'failed', 'created_at' => now(), 'updated_at' => now(), 'ended_at' => now()]);
    DB::table('not_found_log')->insert([['path' => 'old', 'count' => 4, 'first_seen_at' => now(), 'last_seen_at' => now()], ['path' => 'older', 'count' => 2, 'first_seen_at' => now()->subMonth(), 'last_seen_at' => now()->subMonth()]]);

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/tools');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="tool-row-jobs"]\') !== null');
    $needs = "document.querySelector('section[aria-label=\"Needs you\"]').innerText";
    $page->assertScript("{$needs}.includes('One job failed and can be tried again.')")
        ->assertScript("{$needs}.includes('Nothing on this site is backed up yet.')")
        ->assertSee('Readers asked for one missing address this week.')
        ->assertSee('On. Pages are kept ready');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);
    $page->screenshot(true, 'tools-hub-1280');

    $page->click('[data-test="tool-do-clear-cache"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="tool-clear-confirm"]\') !== null');
    $page->click('[data-test="tool-clear-confirm"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Page cache cleared.")');
    $page->assertPathIs('/admin/tools');
    expect(DB::table('security_events')->where('type', 'page_cache.cleared')->count())->toBe(1);

    $page->resize(375, 812)->navigate('/admin/tools');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="tool-row-jobs"]\') !== null');
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->screenshot(true, 'tools-hub-375');
});
