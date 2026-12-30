<?php

/**
 * Tests the kit's list people put in order (issue 1909): dragged with a mouse and a finger,
 * and moved from the keyboard and with its arrows, each move said and the focus kept.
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
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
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
    $this->rows = '#sortable-list ul[aria-label="Steps of the form"]';
    $this->grid = '#sortable-list ul[aria-label="Share buttons"]';

    $this->open = function (int $width = 1280): mixed {
        $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/_catalogue#sortable-list');
        cmWaitUntil($page, "document.querySelector('{$this->grid}') !== null");

        return $page;
    };
    $this->order = fn (string $list): string => "[...document.querySelectorAll('{$list} > li')].map((item) => item.dataset.sortable).join(' ')";
    $this->said = "[...document.querySelectorAll('#sortable-list [role=\"status\"]')].map((line) => line.textContent).join('')";
    $this->focused = 'document.activeElement?.closest("li")?.dataset.sortable + " " + document.activeElement?.dataset.sort';

    // A finger that takes an item by its handle and goes over others, a step at a time, then lets go or gives up.
    $this->finger = fn (mixed $page, string $list, string $from, string $to, string $end = 'pointerup'): mixed => $page->script(<<<JS
        async () => {
            const list = document.querySelector('{$list}');
            list.scrollIntoView({ block: 'center', behavior: 'instant' });
            await new Promise(requestAnimationFrame);
            const grip = list.querySelector('[data-sortable="{$from}"] [data-sort="grip"]');
            const target = list.querySelector('[data-sortable="{$to}"]').getBoundingClientRect();
            const start = grip.getBoundingClientRect();
            const at = (x, y) => ({ bubbles: true, cancelable: true, pointerId: 7, pointerType: 'touch', button: 0, clientX: x, clientY: y });
            const [x, y] = [start.x + start.width / 2, start.y + start.height / 2];
            const item = list.querySelector('[data-sortable="{$from}"]');
            const own = item.getBoundingClientRect();
            const past = item.compareDocumentPosition(list.querySelector('[data-sortable="{$to}"]')) & Node.DOCUMENT_POSITION_FOLLOWING ? 8 : -8;
            // The item's middle ends just past the other's.
            const goal = [x + target.x + target.width / 2 + past - own.x - own.width / 2, y + target.y + target.height / 2 + past - own.y - own.height / 2];
            grip.dispatchEvent(new PointerEvent('pointerdown', at(x, y)));

            for (let step = 1; step <= 10; step += 1) {
                await new Promise(requestAnimationFrame);
                document.dispatchEvent(new PointerEvent('pointermove', at(x + (goal[0] - x) * step / 10, y + (goal[1] - y) * step / 10)));
            }

            await new Promise(requestAnimationFrame);
            const lifted = list.querySelector('[data-lifted]')?.dataset.sortable ?? null;
            document.dispatchEvent('{$end}' === 'Escape' ? new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }) : new PointerEvent('{$end}', at(...goal)));
            await new Promise(requestAnimationFrame);

            return lifted;
        }
        JS);
});

it('moves an item with the arrow keys and with its arrows, saying its new place and keeping the focus', function (): void {
    $page = ($this->open)();
    $grip = fn (string $key): string => "{$this->rows} [data-sortable=\"{$key}\"] [data-sort=\"grip\"]";

    $page->assertAttribute($grip('name'), 'aria-label', 'Move Your name. Place 1 of 4. Use the arrow keys.')
        ->keys($grip('name'), 'ArrowDown');
    cmWaitUntil($page, "{$this->said} === 'Your name is now 2 of 4.'");
    $page->assertScript(($this->order)($this->rows), 'email name about message')->assertScript($this->focused, 'name grip');

    $page->keys($grip('name'), 'End');
    cmWaitUntil($page, "{$this->said} === 'Your name is now 4 of 4.'");
    $page->keys($grip('name'), 'ArrowDown');
    cmWaitUntil($page, "{$this->said} === 'Your name is already last.'");
    $page->keys($grip('email'), 'ArrowUp');
    cmWaitUntil($page, "{$this->said} === 'Email address is already first.'");
    $page->assertScript(($this->order)($this->rows), 'email about message name');

    // An arrow keeps the focus until it has nowhere to go; then the handle has it.
    $page->click("{$this->rows} [data-sortable=\"message\"] [data-sort=\"earlier\"]");
    cmWaitUntil($page, "{$this->said} === 'Message is now 2 of 4.'");
    $page->assertScript($this->focused, 'message earlier')->click("{$this->rows} [data-sortable=\"message\"] [data-sort=\"earlier\"]");
    cmWaitUntil($page, "{$this->said} === 'Message is now 1 of 4.'");
    $page->assertScript($this->focused, 'message grip')->assertScript(($this->order)($this->rows), 'message email about name');
});

it('drags an item with a mouse, up and down', function (): void {
    $page = ($this->open)();

    $page->drag("{$this->rows} [data-sortable=\"name\"] [data-sort=\"grip\"]", "{$this->rows} [data-sortable=\"message\"]");
    cmWaitUntil($page, "{$this->said} !== ''");
    $page->assertScript("{$this->said}.startsWith('Your name is now ')", true)
        ->assertScript(($this->order)($this->rows).".startsWith('email about')", true)
        ->assertScript("document.querySelector('{$this->rows} [data-lifted]')", null)
        ->assertScript($this->focused, 'name grip');
});

it('drags an item with a finger, in rows and in a grid, and puts it back when the drag is given up', function (int $width): void {
    $page = ($this->open)($width);

    expect(($this->finger)($page, $this->rows, 'message', 'name'))->toBe('message');
    cmWaitUntil($page, "{$this->said} === 'Message is now 1 of 4.'");
    $page->assertScript(($this->order)($this->rows), 'message name email about');

    ($this->finger)($page, $this->rows, 'message', 'about', 'Escape');
    ($this->finger)($page, $this->rows, 'message', 'about', 'pointercancel');
    $page->assertScript(($this->order)($this->rows), 'message name email about');

    // In the grid an item goes to the place of the one it is over, on another line too.
    ($this->finger)($page, $this->grid, 'Email', 'Mastodon');
    cmWaitUntil($page, "{$this->said}.includes('Email is now 1 of 5.')");
    $page->assertScript(($this->order)($this->grid), 'Email Mastodon Bluesky WhatsApp Copy link')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    ($this->finger)($page, $this->grid, 'Email', 'Bluesky');
    cmWaitUntil($page, "{$this->said}.includes('Email is now 3 of 5.')");
})->with([1280, 375]);
