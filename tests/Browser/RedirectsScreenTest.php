<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Import\ImportRecords;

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

    // Waits for words a save brings: assertSee looks once, and a slow machine may not have them yet (issue 1890).
    $this->comes = fn (mixed $page, string $words): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($words, JSON_THROW_ON_ERROR).')');

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');

    // Warm the screens before the browser's first visit (I-638, B-356).
    $this->actingAs($this->editor)->get(route('tools.redirects.index'))->assertOk();
    $this->actingAs($this->editor)->get(route('tools.redirects.index', ['tab' => 'not-found']))->assertOk();
});

it('passes axe on Tools › Redirects, its drawer and its 404 log, every target 24 pixels or more, in the light and dark schemes', function (string $scheme): void {
    $item = addrPublished($this->editor, 'Ferry fares');
    rdSaved('/old-fares', item: $item->id);
    rdSaved('/podcast', 'https://podcasts.example.net/ledger', 302);
    rdSaved('/withdrawn', status: 410, on: false);
    rdLogged(['news/ferry-fares-2025' => 312, 'podcast' => 4], 'www.google.com');
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->editor)
        ->navigate('/admin/tools/redirects')
        ->assertSee('Changed addresses need no redirect.')
        ->assertSee('Another site');
    cmNoAccessibilityIssues($page, 3);

    $list = cmSmallTargets($page);

    $page->click('[data-test="redirect-add"]')
        ->assertSee('An address on this site, and where readers who ask for it should go.');
    cmNoAccessibilityIssues($page, 3);

    $drawer = cmSmallTargets($page);

    $page->navigate('/admin/tools/redirects?tab=not-found')
        ->assertSee('One row per address.')
        ->assertPresent('[data-test="not-found-redirected"]');
    cmNoAccessibilityIssues($page, 3);

    $log = cmSmallTargets($page);

    expect($list['small'])->toBe([])
        ->and($list['checked'])->toBeGreaterThan(0)
        ->and($drawer['small'])->toBe([])
        ->and($drawer['checked'])->toBeGreaterThan(0)
        ->and($log['small'])->toBe([])
        ->and($log['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('keeps the space and the letters typed in the search while its answers come, and doesn\'t come back once left (issue 1716)', function (): void {
    rdSaved('/old-page', '/new-page');
    rdSaved('/podcast', '/listen');
    $field = 'input[aria-label="Search redirects"]';
    $page = cmSignIn($this->editor)->navigate('/admin/tools/redirects');

    foreach (['o', 'l', 'd', 'Space'] as $key) {
        $page->page()->locator($field)->press($key);
    }

    // The answer for "old" is in, and the space after it still stands.
    cmWaitUntil($page, "new URLSearchParams(location.search).get('search') === 'old' && !document.body.innerText.includes('/podcast')");
    cmSettled($page);
    $page->assertScript("document.querySelector('{$field}').value", 'old ');

    foreach (['p', 'a', 'g', 'e'] as $key) {
        $page->page()->locator($field)->press($key);
    }

    cmWaitUntil($page, "new URLSearchParams(location.search).get('search') === 'old page'");
    $page->assertScript("document.querySelector('{$field}').value", 'old page');

    // Left before the search has gone, nothing brings the person back.
    $page->page()->locator($field)->press('s');
    $page->script("document.querySelector('nav[aria-label=\"Breadcrumb\"] a[href$=\"/admin/tools\"], nav a[href$=\"/admin/tools\"]').click()");
    cmWaitUntil($page, "location.pathname === '/admin/tools'");
    $page->wait(0.6)->assertPathIs('/admin/tools');
});

it('adds a redirect to a post found by its title, and lists it with the post\'s address (I-872)', function (): void {
    $item = addrPublished($this->editor, 'Ferry fares to Bonny Island rise');

    $page = cmSignIn($this->editor)
        ->navigate('/admin/tools/redirects')
        ->click('[data-test="redirect-add"]')
        ->type('#redirect-from', '/old-fares')
        ->type('#redirect-item-search', 'Bonny')
        ->click('[data-test="redirect-item-option"]')
        ->assertSee('Chosen: Ferry fares to Bonny Island rise')
        ->click('[data-test="redirect-save"]');
    ($this->comes)($page, 'Redirect added. /old-fares now sends readers to “Ferry fares to Bonny Island rise”.');
    ($this->comes)($page, '/ferry-fares-to-bonny-island-rise/');

    expect(DB::table('redirects')->where('source', 'old-fares')->value('target'))->toBe($item->id);
});

it('finds the post by its address, and offers it for an address typed as one (issue 1862)', function (): void {
    $item = addrPublished($this->editor, 'Culinary herbs');

    $page = cmSignIn($this->editor)
        ->navigate('/admin/tools/redirects')
        ->click('[data-test="redirect-add"]')
        ->type('#redirect-from', '/herbs')
        ->type('#redirect-item-search', '/culinary-herbs/')
        ->assertSeeIn('[data-test="redirect-item-option"]', 'Culinary herbs')
        ->click('#redirect-kind-address')
        ->type('#redirect-to', '/culinary-herbs/');
    ($this->comes)($page, 'That’s the address of “Culinary herbs”.');
    $page->click('[data-test="redirect-use-item"]')
        ->assertSee('Chosen: Culinary herbs')
        ->click('[data-test="redirect-save"]');
    ($this->comes)($page, 'Redirect added. /herbs now sends readers to “Culinary herbs”.');

    expect(DB::table('redirects')->where('source', 'herbs')->first(['target_kind', 'target']))->toEqual((object) ['target_kind' => 'content', 'target' => $item->id]);
});

it('keeps Hits and State in view beside long addresses, at 1280 and 1920', function (int $width): void {
    rdSaved('/bedtime-drinks-you-can-use-to-burn-belly-fats/strawberry-and-herb-drink', 'https://homestead.example.net/storage/media/01MAV1TM6WVQQ0WTVN3ZWPEYPY/v1/strawberry-and-herb-drink-before-bed-w1600.webp');

    $page = cmSignIn($this->editor)->resize($width, 900)->navigate('/admin/tools/redirects')
        ->assertSee('/bedtime-drinks-you-can-use-to-burn-belly-fats/strawberry-and-herb-drink');

    $page->assertScript(<<<'JS'
        (() => {
            const scroller = document.querySelector('#list-table-frame [data-slot="scroll-area"]');
            const state = document.querySelector('#list-table-frame th[data-column="state"]').getBoundingClientRect();
            return scroller.scrollWidth <= scroller.clientWidth && state.right <= window.innerWidth;
        })()
        JS, true);
})->with([1280, 1920]);

it('switches a selection off from the bulk bar, Undo switches it back, and deletes a redirect after asking', function (): void {
    rdSaved('/a-old', '/news/');
    rdSaved('/b-old', '/news/');

    $page = cmSignIn($this->editor)
        ->navigate('/admin/tools/redirects')
        ->click('[aria-label="Select all 2 redirects shown"]')
        ->assertSee('2 selected')
        ->click('[role="region"][aria-label="Bulk actions"] >> text="Switch off"');
    ($this->comes)($page, '2 redirects switched off. They send nobody on until they’re on again.');
    $page->click('Undo');
    ($this->comes)($page, 'Undone.');
    $page->click('[aria-label="More actions for the redirect from /a-old"]')
        ->click('[role="menuitem"] >> text="Delete"')
        ->assertSee('Delete the redirect from /a-old?')
        ->click('[role="dialog"] >> text="Delete redirect"');
    ($this->comes)($page, 'Redirect deleted. /a-old no longer sends readers on.');

    expect(DB::table('redirects')->pluck('enabled', 'source')->all())->toBe(['b-old' => true]);
});

it('shows an imported site’s old attachment pages as one line, and switches them all off and on again (issue 1860)', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $source = ImportRecords::source();
    $run = ImportRecords::run($source);

    foreach ([12, 13] as $id) {
        $media = mediaUpload($this->editor, mediaJpeg(100 + $id, 100), "photo-{$id}.jpg");
        ImportRecords::entry($source, $run, 'attachment', (string) $id, 'created', ['teme_type' => 'media', 'teme_id' => $media->id, 'facts' => json_encode(['parent' => 0, 'page_path' => "photo-{$id}"])]);
    }

    rdSaved('/old-fares', '/fares/');
    $page = cmSignIn($this->editor)->navigate('/admin/tools/redirects')
        ->assertSee('Old attachment pages of old.example')
        ->assertSee('2 addresses WordPress made for pictures and files.');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);

    $page->click('[data-test="attachment-pages"] button');
    ($this->comes)($page, 'Old attachment pages switched off.');
    ($this->comes)($page, 'Each answers “not found”.');
    $page->click('Undo');
    ($this->comes)($page, 'Each leads to the post its file was uploaded for, or to the file.');

    $page->resize(375, 812)->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
});

it('makes a redirect from a logged address, and marks another as gone in one click (I-871)', function (): void {
    rdLogged(['news/ferry-fares-2025' => 312, 'advertise-with-us' => 21]);

    $page = cmSignIn($this->editor)
        ->navigate('/admin/tools/redirects?tab=not-found')
        ->click('[aria-label="Create a redirect from /news/ferry-fares-2025"]')
        ->assertValue('#redirect-from', '/news/ferry-fares-2025')
        ->click('#redirect-kind-address')
        ->type('#redirect-to', '/news/')
        ->click('[data-test="redirect-save"]');
    ($this->comes)($page, 'Redirect added. /news/ferry-fares-2025 now sends readers to /news/.');
    $page->click('[aria-label="Mark /advertise-with-us as gone"]');
    ($this->comes)($page, 'Marked as gone. /advertise-with-us now answers 410 (gone).');

    expect(DB::table('redirects')->orderBy('source')->pluck('status', 'source')->all())->toBe(['advertise-with-us' => 410, 'news/ferry-fares-2025' => 301]);
});

it('offers a redirect just after a published post is trashed, and the form opens with its address (I-856)', function (): void {
    addrPublished($this->editor, 'Harbour news');

    $page = cmSignIn($this->editor)
        ->navigate('/admin/posts')
        // Trash is in the row's menu (I-3398).
        ->click('[aria-label="More actions for Harbour news"]')
        ->click('[role="menu"] [data-action="trash"]');
    ($this->comes)($page, 'Moved to the trash. Links to /harbour-news/ no longer reach it.');
    $page->click('Add a redirect for its address')
        ->assertValue('#redirect-from', '/harbour-news/')
        ->click('#redirect-kind-address')
        ->type('#redirect-to', '/news/')
        ->click('[data-test="redirect-save"]');
    ($this->comes)($page, 'Redirect added. /harbour-news now sends readers to /news/.');
    $page->assertPathIs('/admin/tools/redirects');
});
