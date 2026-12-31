<?php

declare(strict_types=1);

use App\Domain\Addresses\AddressSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Jobs\JobsFixtures;
use Tests\Fixtures\Languages\Languages;

require_once __DIR__.'/../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

// Small faults people met every day (the first batch of 5.0's bugs), each as
// somebody meets it on the screen.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // An article with one picture, opened with the picture chosen.
    $this->picture = function (int $width, int $height): mixed {
        $item = docSave(lifecycleDraft($this->admin, 'Harbour news'), $this->admin, docWith(docText('The festival is on.'), pageImageNode(pageImage($this->admin, 1600, 900), '01K5Z9P2QH7N3X4C8V6B0M1T3D')));
        $edit = "/admin/content/{$item->id}/edit";
        $this->actingAs($this->admin)->get($edit)->assertOk();
        $page = cmNavigate(cmSignIn($this->admin)->resize($width, $height), $edit);
        // On a phone the menu is a drawer, so cmEditorSettled's folded menu never comes.
        $width < 640 ? cmWaitUntil($page, "document.querySelector('.teme-prose .node-image img') !== null") : cmEditorSettled($page);
        // From the line above it, down onto the picture: the same on a phone and a computer.
        $page->click('.teme-prose > p:first-child')->keys('.teme-prose', 'End')->keys('.teme-prose', 'ArrowDown');

        return cmWaitUntil($page, "document.querySelector('.teme-prose [data-slot=\"card-tools\"]') !== null");
    };
});

it('shows the Alt text box in the Image panel, three lines high and like the boxes beside it (issue 2030)', function (): void {
    $page = ($this->picture)(1440, 900);
    // The panel's own boxes: the card has a short Alt text box of its own.
    $box = fn (string $label): string => "Array.from(document.querySelectorAll('label')).filter((label) => label.closest('.teme-prose') === null && label.textContent.trim() === '{$label}').map((label) => document.getElementById(label.htmlFor)).find((box) => box !== null && box.getClientRects().length > 0)";

    cmWaitUntil($page, "({$box('Alt text')})?.getBoundingClientRect().height >= 60");
    $page->assertScript("getComputedStyle({$box('Alt text')}).borderTopColor === getComputedStyle({$box('Credit')}).borderTopColor && getComputedStyle({$box('Alt text')}).borderTopWidth === '1px'");

    // It grows with what is typed, and nothing of it is cut off.
    $page->script("() => { const box = {$box('Alt text')}; Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set.call(box, 'Boats at dawn in the old harbour. '.repeat(20)); box.dispatchEvent(new Event('input', { bubbles: true })); }");
    cmWaitUntil($page, "({$box('Alt text')}).getBoundingClientRect().height > 120 && ({$box('Alt text')}).scrollHeight <= ({$box('Alt text')}).clientHeight + 1");
});

it('keeps a picture’s buttons apart and on the screen on a phone (issue 2031)', function (): void {
    $page = ($this->picture)(390, 844);
    $buttons = "[...document.querySelectorAll('.teme-prose [data-slot=\"card-head\"] button')].filter((button) => button.getClientRects().length > 0)";

    expect($page->script("() => { const all = {$buttons}.map((button) => ({ name: button.getAttribute('aria-label') ?? button.textContent.trim(), box: button.getBoundingClientRect() })); const wrong = all.filter(({ box }) => box.left < 0 || box.right > window.innerWidth).map(({ name }) => name + ' leaves the screen'); all.forEach((one, at) => all.slice(at + 1).forEach((other) => { if (one.box.left < other.box.right - 1 && other.box.left < one.box.right - 1 && one.box.top < other.box.bottom - 1 && other.box.top < one.box.bottom - 1) { wrong.push(one.name + ' is on ' + other.name); } })); return wrong; }"))->toBe([])
        ->and($page->script("() => {$buttons}.length"))->toBeGreaterThan(5)
        // The drag handle stands clear of the card's name and buttons (issue 2073).
        ->and($page->script("() => { const handle = document.querySelector('[data-test=\"block-handle\"][data-source=\"selection\"]').getBoundingClientRect(); const head = document.querySelector('.teme-prose [data-slot=\"card-head\"]'); return [head.querySelector('span'), ...{$buttons}].every((part) => { const box = part.getBoundingClientRect(); return box.left >= handle.right - 1 || box.top >= handle.bottom - 1 || box.bottom <= handle.top + 1; }); }"))->toBeTrue();
    $page->screenshot(false, 'picture-phone');
});

it('keeps the foot of the Media window to one row on a phone until something is chosen (issue 2035)', function (): void {
    $image = pageImage($this->admin, 1600, 900);
    $item = lifecycleDraft($this->admin, 'Harbour news');
    $page = cmNavigate(cmSignIn($this->admin)->resize(390, 844), '/admin/_catalogue#media-picker');
    cmWaitUntil($page, "document.querySelector('[data-test=\"catalogue-picker-featured\"]') !== null");
    $page->click('[data-test="catalogue-picker-featured"]');
    shellSettled($page, '[data-slot="dialog-content"]');
    $foot = "document.querySelector('[data-test=\"media-modal-cancel\"]').parentElement.getBoundingClientRect()";
    cmWaitUntil($page, "document.querySelector('[data-media-id=\"{$image->id}\"]') !== null && {$foot}.height < 80");

    $page->click('[role="dialog"] [role="option"][data-media-id="'.$image->id.'"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"media-modal-tray\"] li') !== null");
    // What is chosen stands above the buttons, which stay on the screen.
    $page->assertScript("document.querySelector('[data-test=\"media-modal-tray\"]').getBoundingClientRect().bottom <= document.querySelector('[data-test=\"media-modal-use\"]').getBoundingClientRect().top + 1 && {$foot}.bottom <= window.innerHeight");
    expect($item->id)->not->toBeEmpty();
})->group('catalogue');

it('says at once that a list is loading its new number of rows (issue 2043)', function (): void {
    foreach (range(1, 3) as $number) {
        lifecycleDraft($this->admin, "Note {$number}");
    }

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/posts');
    cmWaitUntil($page, "document.querySelector('[data-test=\"pager-rows\"] input') !== null");
    $page->script("() => { window.sawBusy = false; new MutationObserver(() => { window.sawBusy ||= document.querySelector('[data-test=\"pager-rows-busy\"]')?.textContent.includes('Loading') === true; }).observe(document.body, { childList: true, subtree: true }); }");
    $page->fill('[data-test="pager-rows"] input', '2')->keys('[data-test="pager-rows"] input', 'Enter');

    cmWaitUntil($page, "window.sawBusy && document.querySelectorAll('table tbody tr').length === 2 && document.querySelector('[data-test=\"pager-rows-busy\"]') === null");
});

it('goes to the page typed on a phone when the box is left, as Done on a number pad does (issue 1683)', function (): void {
    foreach (range(1, 4) as $number) {
        lifecycleDraft($this->admin, "Note {$number}");
    }

    $this->admin->forceFill(['preferences' => ['lists.per_page' => 1]])->save();
    $page = cmNavigate(cmSignIn($this->admin)->resize(375, 812), '/admin/posts');
    cmWaitUntil($page, "document.querySelector('[aria-label=\"Page number\"]') !== null");
    $page->fill('[aria-label="Page number"]', '3');
    $page->script("document.querySelector('[aria-label=\"Page number\"]').focus()");
    $page->script('document.activeElement.blur()');

    cmWaitUntil($page, "new URLSearchParams(window.location.search).get('page') === '3' && document.querySelector('[aria-label=\"Page number\"]').value === '3'");
});

it('says so when a network’s keys can’t be saved, and keeps what was typed (issue 1642)', function (): void {
    useKeysProvider();
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/settings/connected_accounts');
    cmWaitUntil($page, "document.querySelector('[data-test=\"accounts-keys-open-example-social\"]') !== null");
    $page->click('[data-test="accounts-keys-open-example-social"]')->fill('#accounts-client-id-example-social', 'id-1')->fill('#accounts-client-secret-example-social', 'secret-1');
    $page->script("XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }");
    $page->click('[data-test="accounts-keys-save-example-social"]');
    cmWaitUntil($page, "document.body.innerText.includes('Teme couldn’t reach the server.') && document.querySelector('#accounts-client-id-example-social').value === 'id-1'");
});

it('counts a language among the filters, and clears it (issue 1636)', function (): void {
    Languages::set(['fr']);
    lifecycleDraft($this->admin, 'Harbour news');

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/posts?language=fr');
    // Beside the filters, not only in the empty list.
    cmWaitUntil($page, "document.querySelector('[data-test=\"clear-filters\"]') !== null");
    $page->click('[data-test="clear-filters"]');
    cmWaitUntil($page, "new URLSearchParams(window.location.search).get('language') === null && document.body.innerText.includes('Harbour news')");
});

it('makes new recovery codes once asked, and shows them (issue 1524)', function (): void {
    $old = ['old-code-one', 'old-code-two'];
    $this->admin->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode($old)), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($this->admin);

    $page = cmNavigate(visit('/admin/login'), '/admin/login');
    $page->type('email', $this->admin->email)->type('password', 'password')->click('[data-test="login-button"]');
    cmWaitUntil($page, "location.pathname.includes('two-factor')");
    $page->click('button:has-text("recovery code")')->type('input[name="recovery_code"]', $old[0])->click('button[type="submit"]');
    cmWaitUntil($page, "location.pathname === '/admin'");
    cmNavigate($page, '/admin/account/security');
    cmWaitUntil($page, "document.querySelector('[data-test=\"new-recovery-codes\"]') !== null");
    $before = $this->admin->refresh()->recoveryCodes();

    $page->click('[data-test="new-recovery-codes"]');
    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]')?.textContent.includes('The codes you have now stop working.') === true");
    $page->click('[role="dialog"] button:text-is("Make new codes")');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"recovery-codes\"] li').length === 8");
    $now = $this->admin->refresh()->recoveryCodes();

    expect(array_intersect($now, $before))->toBe([]);
    $page->assertScript("document.querySelector('[data-test=\"recovery-codes\"]').textContent.includes(".json_encode($now[0]).')');
    cmNoAccessibilityIssues($page, 3);
});

it('draws an item read in the bell’s panel as soon as it is marked (issue 1536)', function (): void {
    foreach (['First', 'Second'] as $title) {
        JobsFixtures::inboxItem($this->admin->id, ['kind' => 'job.finished', 'body' => ['title' => $title, 'text' => 'Done.', 'link' => null]]);
    }

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/posts');
    $page->click('[data-test="inbox-bell"]');
    $unread = "document.querySelectorAll('[data-test=\"inbox-panel\"] [data-test=\"inbox-item\"][data-read=\"false\"]').length";
    cmWaitUntil($page, "{$unread} === 2");

    $page->click('[data-test="inbox-panel"] li:first-child [data-test="inbox-mark-read"]');
    cmWaitUntil($page, "{$unread} === 1");
    expect(DB::table('inbox_items')->whereNull('read_at')->count())->toBe(1);
});

it('keeps a new region card that needed no change when Done is pressed, and Cancel still removes one (issue 1539)', function (): void {
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => []]);
    themeActivate('default');
    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/regions');
    $page->click('[data-test="region-create"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-panel\"]') !== null");
    $rows = "document.querySelectorAll('[data-test=\"region-card-row\"]').length";
    $add = function () use ($page): void {
        $page->click('[data-test="region-add-card"]')->click('[data-test="add-card-dialog"] [data-card="featured-posts"]');
        cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-editor\"] [data-node-view-wrapper]') !== null");
        shellSettled($page, '[data-test="edit-card-dialog"]');
    };

    $add();
    $page->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-dialog\"]') === null && {$rows} === 1");

    $add();
    $page->click('[data-test="edit-card-dialog"] button:text-is("Cancel")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-dialog\"]') === null && {$rows} === 1");
});

it('says nothing is unsaved once a type is saved, and shows the address a type is about to get (issues 1717 and 1739)', function (): void {
    $admin = ctAdmin();
    ctCreate($admin, ['key' => 'note', 'singular' => 'Note', 'plural' => 'Notes', 'segment' => 'notes', 'public' => false, 'archive' => false, 'searchable' => false, 'comments' => null]);
    $bar = "document.querySelector('[data-test=\"save-bar\"]')";
    $page = cmNavigate(cmSignIn($admin)->resize(1280, 900), '/admin/types/note');
    cmWaitUntil($page, "document.querySelector('#type-public') !== null");

    $page->click('#type-public');
    cmWaitUntil($page, "document.body.innerText.includes('/notes/{slug}/ once you save.') && !document.body.innerText.includes('None: not public')");

    // A space at the end, which the server doesn't keep.
    $page->fill('#type-plural', 'Notes ')->click('[data-test="type-save"]');
    cmWaitUntil($page, "document.body.innerText.includes('Change in Settings › Addresses') && ({$bar} === null || {$bar}.hidden || {$bar}.getBoundingClientRect().height === 0)");
});

it('takes the posts page away again on Reading (issue 1680)', function (): void {
    $welcome = addrPublished($this->admin, 'Welcome', 'page');
    $news = addrPublished($this->admin, 'All news', 'page');
    addrChange($this->admin, ['frontShows' => AddressSettings::FRONT_PAGE, 'frontPageId' => $welcome->id, 'postsPageId' => $news->id]);

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), '/admin/settings/reading');
    cmWaitUntil($page, "document.querySelector('[data-test=\"field-posts_page_id-remove\"]') !== null");
    // The home page itself must be a page, so it has no Remove.
    $page->assertNotPresent('[data-test="field-front_page_id-remove"]')
        ->click('[data-test="field-posts_page_id-remove"]');
    cmWaitUntil($page, "document.querySelector('input[name=\"posts_page_id\"]').value === '' && document.activeElement?.id === 'field-posts_page_id'");
    $page->click('[data-test="save-bar"] button[type="submit"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]').hidden || document.querySelector('[data-test=\"save-bar\"]').getBoundingClientRect().height === 0");

    app()->forgetScopedInstances();
    expect(AddressSettings::current()->postsPageId)->toBe('');
});
