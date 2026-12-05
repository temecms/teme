<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// What the editor says after Publish or Update (issue 14): a toast with a way
// to see the result, the missing alt text left to the Checks list and the
// image card, and a side panel that is not redrawn.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');

    // A draft with one image that has no alt text.
    $this->draft = docSave(lifecycleDraft($this->editor, 'Harbour news'), $this->editor, docWith(
        docText('The ferry leaves the harbour at nine.'),
        pageImageNode(pageImage($this->editor, 1600, 900), (string) Str::ulid()),
    ));
    $this->edit = fn (Content $item): string => "/admin/content/{$item->id}/edit";

    // Waits for words on the page, or within one element.
    $this->textShown = fn (mixed $page, string $text, string $within = 'body'): mixed => cmWaitUntil($page, '(document.querySelector('.json_encode($within, JSON_THROW_ON_ERROR).")?.innerText ?? '').includes(".json_encode($text, JSON_THROW_ON_ERROR).')');

    // Publishes the open draft through its confirmation.
    $this->publish = function (mixed $page): void {
        $page->click('[aria-label="Post settings"] button:text-is("Publish")');
        cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') !== null && [...document.querySelectorAll('[data-slot=\"dialog-content\"], [data-slot=\"dialog-overlay\"]')].flatMap((element) => element.getAnimations()).filter((animation) => animation.playState === 'running').length === 0");
        $page->click('[role="dialog"] button:text-is("Publish")');
        cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null");
    };

    // The toast's own words.
    $this->toast = '[data-test="flash-toast"]';

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get(($this->edit)($this->draft))->assertOk();
});

it('says "Published." in a toast with a link to the post, and no alt-text words', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    ($this->publish)($page);
    ($this->textShown)($page, 'Published.', $this->toast);

    $page->assertSeeIn('[data-test="flash-toast-link"]', 'View post')
        ->assertScript("new URL(document.querySelector('[data-test=\"flash-toast-link\"]').href).pathname === '/harbour-news/'")
        ->assertScript("document.querySelector('[data-test=\"flash-toast-link\"]').target === '_blank'")
        ->assertScript("document.querySelector('[data-test=\"flash-toast-link\"] .sr-only').textContent === '(opens in a new tab)'")
        ->assertScript("!document.querySelector('{$this->toast}').innerText.toLowerCase().includes('alt')")
        // The rail keeps no green box: its own notice line says nothing of it.
        ->assertScript("![...document.querySelectorAll('[aria-label=\"Post settings\"] [role=\"status\"]')].some((line) => line.innerText.includes('Published.'))");
});

it('says "Updated." in a toast with the same link after a later save', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' rise');

    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->click('[aria-label="Post settings"] button:text-is("Update")');

    ($this->textShown)($page, 'Updated.', $this->toast);

    $page->assertSeeIn('[data-test="flash-toast-link"]', 'View post');
});

it('names the page type in its link', function (): void {
    $live = addrPublished($this->editor, 'About the ferry', 'page');

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' line');

    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->click('[aria-label="Page settings"] button:text-is("Update")');

    ($this->textShown)($page, 'Updated.', $this->toast);

    $page->assertSeeIn('[data-test="flash-toast-link"]', 'View page');
});

it('leaves the missing alt text to Checks: Show goes to the image, and its card carries the mark', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    ($this->textShown)($page, '1 image in the body has no alt text', '[data-test="rail-check-alt"]');

    $card = "document.querySelectorAll('.teme-prose > *')[1]";

    $page->assertScript("{$card}.textContent.includes('Alt text missing')");

    $page->click('[data-test="rail-check-alt"] button:text-is("Show")');

    cmWaitUntil($page, "{$card}.classList.contains('ProseMirror-selectednode') && document.activeElement?.closest('.ProseMirror') !== null");
    $page->assertScript("(() => { const box = {$card}.getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })()");
});

it('does not redraw or move the side panel when an update lands', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' rise');

    $nodes = [
        'checks' => '[data-test="rail-checks"]',
        'tags' => '[data-test="rail-terms-tag"]',
    ];

    // One element of each part of the panel, kept by reference, and where the Checks list sits.
    cmWaitUntil($page, collect($nodes)->map(fn (string $selector): string => 'document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).') !== null')->implode(' && ')." && document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->script('window.__kept = {'.collect($nodes)->map(fn (string $selector, string $name): string => $name.': document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).')')->implode(', ').", top: document.querySelector('[data-test=\"rail-checks\"]').getBoundingClientRect().top}; true");

    $page->click('[aria-label="Post settings"] button:text-is("Update")');
    ($this->textShown)($page, 'Updated.', $this->toast);

    // The same nodes are still in the page, and nothing above them grew: no remount, no jump.
    $page->assertScript('document.body.contains(window.__kept.checks) && document.body.contains(window.__kept.tags)')
        ->assertScript("window.__kept.checks === document.querySelector('[data-test=\"rail-checks\"]') && window.__kept.tags === document.querySelector('[data-test=\"rail-terms-tag\"]')")
        ->assertScript("Math.abs(document.querySelector('[data-test=\"rail-checks\"]').getBoundingClientRect().top - window.__kept.top) < 1");
});

it('passes axe with the toast and its link on screen, light and dark', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    ($this->publish)($page);
    ($this->textShown)($page, 'View post', $this->toast);
    cmWaitUntil($page, "document.getAnimations().every((animation) => animation.playState !== 'running')");

    expect(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);
