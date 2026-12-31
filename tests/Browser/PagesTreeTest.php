<?php

/**
 * Tests the Pages tree in a browser (issue 57): a page dragged before, after and onto
 * another, moved from the keyboard and from its menu, put back with Undo, and Under in the
 * editor and in Quick edit.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Tree\PageTree;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');
    $made = [];

    foreach (['About us' => null, 'Our newsroom' => 'About us', 'Editorial standards' => 'About us', 'Contact' => null, 'Advertise with us' => null, 'Privacy policy' => null] as $title => $parent) {
        $made[$title] = addrPublished($this->admin, $title, 'page');
        PageTree::place($made[$title], $parent === null ? null : $made[$parent], count($made), $this->admin);
    }

    $this->pages = $made;
    $this->row = fn (string $title): string => "[data-node=\"{$made[$title]->id}\"]";

    // Every page in the order it is drawn, each with a dash for each page above it.
    $this->tree = "[...document.querySelectorAll('[data-node]')].map((row) => '-'.repeat([...document.querySelectorAll('main li')].filter((item) => item.contains(row)).length - 1) + row.querySelector('a').textContent).join('|')";
    $this->is = fn (mixed $page, string $tree): mixed => cmWaitUntil($page, $this->tree.' === '.json_encode($tree, JSON_THROW_ON_ERROR));
    $this->said = fn (mixed $page, string $words): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($words, JSON_THROW_ON_ERROR).')');
    $this->open = function (int $width = 1440, int $height = 900): mixed {
        $page = cmNavigate(cmSignIn($this->admin)->resize($width, $height), '/admin/pages/tree');
        ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Contact|Advertise with us|Privacy policy');

        return $page;
    };

    // A page held by its handle, taken to a part of another's row (0 its top, 1 its foot), then let go or given up.
    $this->drag = fn (mixed $page, string $from, string $to, float $part, string $end = 'pointerup'): mixed => $page->script(<<<JS
        async () => {
            const grip = document.querySelector('{$from} [data-tree="grip"]'), row = document.querySelector('{$to}');
            row.scrollIntoView({ block: 'center', behavior: 'instant' });
            await new Promise(requestAnimationFrame);
            const start = grip.getBoundingClientRect(), box = row.getBoundingClientRect();
            const at = (x, y) => ({ bubbles: true, cancelable: true, pointerId: 7, pointerType: 'touch', button: 0, clientX: x, clientY: y });
            const [x, y] = [start.x + start.width / 2, start.y + start.height / 2], goal = [x + 40, box.y + box.height * {$part}];
            grip.dispatchEvent(new PointerEvent('pointerdown', at(x, y)));

            for (let step = 1; step <= 8; step += 1) {
                await new Promise(requestAnimationFrame);
                document.dispatchEvent(new PointerEvent('pointermove', at(x + (goal[0] - x) * step / 8, y + (goal[1] - y) * step / 8)));
            }

            await new Promise((done) => setTimeout(done, 60));
            const seen = [row.dataset.landing ?? null, document.querySelector('[data-test="tree-held"]')?.textContent ?? null];
            document.dispatchEvent('{$end}' === 'Escape' ? new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }) : new PointerEvent('{$end}', at(...goal)));

            return seen;
        }
        JS);
});

it('drags a page under another, before one and after one, and puts it back with Undo', function (int $width, int $height): void {
    $page = ($this->open)($width, $height);

    expect(($this->drag)($page, ($this->row)('Contact'), ($this->row)('Our newsroom'), 0.5))->toBe(['in', 'Contact']);
    ($this->is)($page, 'About us|-Our newsroom|--Contact|-Editorial standards|Advertise with us|Privacy policy');
    ($this->said)($page, '“Contact” is now at /about-us/our-newsroom/contact/. The old address leads there.');
    cmWaitUntil($page, "document.activeElement?.closest('[data-node]')?.dataset.node === '{$this->pages['Contact']->id}'");

    $page->click('[data-test="flash-toast"] >> text="Undo"');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Contact|Advertise with us|Privacy policy');
    expect(addrCurrent('content', $this->pages['Contact']->id))->toBe('contact');

    expect(($this->drag)($page, ($this->row)('Privacy policy'), ($this->row)('Editorial standards'), 0.1))->toBe(['before', 'Privacy policy']);
    ($this->is)($page, 'About us|-Our newsroom|-Privacy policy|-Editorial standards|Contact|Advertise with us');
    expect(($this->drag)($page, ($this->row)('Contact'), ($this->row)('Advertise with us'), 0.9))->toBe(['after', 'Contact']);
    ($this->is)($page, 'About us|-Our newsroom|-Privacy policy|-Editorial standards|Advertise with us|Contact');
    ($this->said)($page, '“Contact” moved down.');

    // Nowhere under itself, and nothing moves when the drag is given up.
    expect(($this->drag)($page, ($this->row)('About us'), ($this->row)('Our newsroom'), 0.5))->toBe([null, 'About us'])
        ->and(($this->drag)($page, ($this->row)('Contact'), ($this->row)('About us'), 0.5, 'Escape'))->toBe(['in', 'Contact'])
        ->and(($this->drag)($page, ($this->row)('Contact'), ($this->row)('About us'), 0.5, 'pointercancel'))->toBe(['in', 'Contact']);
    ($this->is)($page, 'About us|-Our newsroom|-Privacy policy|-Editorial standards|Advertise with us|Contact');
})->with(['a computer' => [1440, 900], 'a phone' => [375, 812]]);

it('moves a page with the arrow keys from its handle, which keeps the focus', function (): void {
    $page = ($this->open)();
    $grip = ($this->row)('Advertise with us').' [data-tree="grip"]';
    $keeps = "document.activeElement?.closest('[data-node]')?.dataset.node === '{$this->pages['Advertise with us']->id}' && document.activeElement.dataset.tree === 'grip'";

    $page->keys($grip, 'ArrowUp');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Advertise with us|Contact|Privacy policy');
    cmWaitUntil($page, $keeps);
    $page->keys($grip, 'ArrowRight');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|-Advertise with us|Contact|Privacy policy');
    cmWaitUntil($page, $keeps);
    $page->keys($grip, 'ArrowLeft');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Advertise with us|Contact|Privacy policy');
    cmWaitUntil($page, $keeps);
    $page->keys($grip, 'ArrowDown');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Contact|Advertise with us|Privacy policy');
});

it('moves a page from its menu, and Move under… shows the address it would have', function (int $width, int $height): void {
    $page = ($this->open)($width, $height);
    $more = ($this->row)('Contact').' [data-tree="more"]';

    $page->click($more)->click('[role="menu"] >> text="Put it under “About us”"');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|-Contact|Advertise with us|Privacy policy');
    $page->click($more)->click('[role="menu"] >> text="Take it out of “About us”"');
    ($this->is)($page, 'About us|-Our newsroom|-Editorial standards|Contact|Advertise with us|Privacy policy');

    $page->click($more)->click('[role="menu"] >> text="Move under…"');
    shellSettled($page, '[data-test="move-under-dialog"]');
    $page->assertSeeIn('#move-under-address', 'Its address stays the same.')
        ->click("#move-under-{$this->pages['Our newsroom']->id}")
        ->assertSeeIn('#move-under-address', 'Its address becomes /about-us/our-newsroom/contact/. The old one leads there.')
        // Never under itself.
        ->assertNotPresent("#move-under-{$this->pages['Contact']->id}");
    cmNoAccessibilityIssues($page, 3);
    $page->click('[data-test="move-under-dialog"] >> text="Move"');
    ($this->is)($page, 'About us|-Our newsroom|--Contact|-Editorial standards|Advertise with us|Privacy policy');
    expect(addrCurrent('content', $this->pages['Contact']->id))->toBe('about-us/our-newsroom/contact');

    // Cancelled, the focus goes back to the menu's button.
    $page->click($more)->click('[role="menu"] >> text="Move under…"');
    shellSettled($page, '[data-test="move-under-dialog"]');
    $page->click('[data-test="move-under-dialog"] >> text="Cancel"');
    cmWaitUntil($page, "document.activeElement?.closest('[data-node]')?.dataset.node === '{$this->pages['Contact']->id}' && document.activeElement.dataset.tree === 'more'");
})->with(['a computer' => [1440, 900], 'a phone' => [375, 812]]);

it('folds, finds and passes axe with every target 24 pixels or more', function (int $width, int $height, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = ($this->open)($width, $height);

    $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);
    $page->click('[aria-label="Hide the 2 pages under About us"]');
    ($this->is)($page, 'About us|Contact|Advertise with us|Privacy policy');
    $page->type('[aria-label="Find a page in the tree"]', 'news');
    ($this->is)($page, 'About us|-Our newsroom');
    $page->type('[aria-label="Find a page in the tree"]', 'nothing like it');
    ($this->said)($page, 'No page has those words.');
})->with([
    'a computer, light' => [1440, 900, 'light'],
    'a computer, dark' => [1440, 900, 'dark'],
    'a phone, light' => [375, 812, 'light'],
    'a phone, dark' => [375, 812, 'dark'],
]);

it('changes Under in the editor and in Quick edit', function (): void {
    $contact = $this->pages['Contact'];
    $page = cmNavigate(cmSignIn($this->admin)->resize(1440, 900), "/admin/content/{$contact->id}/edit");
    cmWaitUntil($page, "document.getElementById('editor-under') !== null");

    $page->assertSeeIn('#editor-under', 'No page: the top level')->click('#editor-under');
    cmWaitUntil($page, "[...document.querySelectorAll('[role=\"option\"]')].some((option) => option.textContent.includes('/about-us/our-newsroom/'))");
    $page->type('[data-slot="combobox-input"]', 'about');
    cmWaitUntil($page, "document.querySelectorAll('[role=\"option\"]').length === 1");
    $page->click('[role="option"]');
    ($this->said)($page, '“Contact” is now at /about-us/contact/. The old address leads there.');
    $page->assertSeeIn('#editor-under', 'About us');
    expect(addrCurrent('content', $contact->id))->toBe('about-us/contact');

    cmNavigate($page, '/admin/pages?search=contact');
    cmWaitUntil($page, 'document.querySelector("table tbody tr") !== null');
    $page->click('[aria-label="Actions for Contact"] >> text="Quick edit"');
    shellSettled($page, '[data-test="quick-edit-fields"]');
    $page->assertSeeIn("#parent-{$contact->id}", 'About us')->click("#parent-{$contact->id}");
    cmWaitUntil($page, "[...document.querySelectorAll('[role=\"option\"]')].some((option) => option.textContent.includes('No page: the top level'))");
    $page->click('[role="option"] >> text="No page: the top level"')
        ->click('[data-test="quick-edit-actions"] >> text="Save"');
    ($this->said)($page, 'Saved and published.');

    expect(addrCurrent('content', $contact->id))->toBe('contact')
        ->and(DB::table('contents')->where('id', $contact->id)->value('parent_id'))->toBeNull();
});
