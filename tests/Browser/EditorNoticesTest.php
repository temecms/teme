<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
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
        $page->click('[aria-label="Post settings"] button:text-is("Publish…")');
        cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') !== null && [...document.querySelectorAll('[data-slot=\"dialog-content\"], [data-slot=\"dialog-overlay\"]')].flatMap((element) => element.getAnimations()).filter((animation) => animation.playState === 'running').length === 0");
        $page->click('[role="dialog"] button:text-is("Publish")');
        ($this->textShown)($page, 'Your post is live', $this->card);
    };

    $this->card = '[data-test="live-card"]';
    // The toast's own words.
    $this->toast = '[data-test="flash-toast"]';

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get(($this->edit)($this->draft))->assertOk();
});

it('ends a first publication with what to do next: view it, copy its link, share it (issue 1377)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    ($this->publish)($page);

    $page->assertSeeIn($this->card, '/harbour-news/')
        ->assertScript("new URL(document.querySelector('{$this->card} a[href]').href).pathname === '/harbour-news/' && document.querySelector('{$this->card} a[href]').target === '_blank'")
        ->assertScript("[...document.querySelectorAll('{$this->card} section a')].map((link) => link.firstChild.textContent.trim() + ':' + new URL(link.href).searchParams.toString().includes('harbour-news')).join('|')", 'WhatsApp:true|Facebook:true|X:true|LinkedIn:true')
        ->assertScript("!document.querySelector('{$this->card}').innerText.toLowerCase().includes('alt')")
        // The card says it, so no message says it again.
        ->assertNotPresent($this->toast)
        ->click("{$this->card} button:text-is(\"Keep editing\")");

    // Nothing waits, so there is nothing to save or update, only to look at.
    ($this->textShown)($page, 'Live, and up to date.', '[data-test="readers-see"]');
    $page->assertNotPresent('[data-test="editor-save"]')
        ->assertNotPresent('[data-test="editor-decision"]')
        ->click('[data-test="editor-live-card"]');
    ($this->textShown)($page, 'Your post is live', $this->card);
});

it('says what readers see before and after an update, naming the type (issue 1377)', function (string $type, string $noun): void {
    $live = addrPublished($this->editor, 'About the ferry', $type);

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' line');

    ($this->textShown)($page, 'You have changes readers can’t see yet.', '[data-test="readers-see"]');
    $page->assertSeeIn('[data-test="editor-save"]', 'Save, not live yet');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->click("[data-test=\"editor-decision\"] button:text-is(\"Update the live {$noun}\")");

    ($this->textShown)($page, 'Updated. Readers see your changes now.', $this->toast);
    ($this->textShown)($page, 'Live, and up to date.', '[data-test="readers-see"]');
    $page->click("{$this->toast} button:text-is(\"View or share\")");
    ($this->textShown)($page, "Your {$noun} is live", $this->card);
})->with(['a post' => ['post', 'post'], 'a page' => ['page', 'page']]);

it('offers no sharing for a post only the team may read (issue 1377)', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');
    app(ChangeVisibility::class)->execute(new ChangeVisibilityInput((string) $live->id, 'private', null, (string) $this->editor->id));

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    // Who reads it, its comments and its author stay in view, as people know them; the rest waits under More settings.
    $page->assertSeeIn('[data-test="publish-section"] #editor-visibility', 'Private')
        ->assertPresent('[data-test="publish-section"] #editor-discussion')
        ->assertPresent('[data-test="publish-section"] #editor-author')
        ->assertNotPresent('[data-test="editor-unpublish"]')
        ->click('[data-test="editor-live-card"]');
    ($this->textShown)($page, 'Only the people you chose can read it.', $this->card);
    $page->assertDontSeeIn($this->card, 'Share it');
});

it('takes a live post off the site once asked, keeping what was typed (issue 1377)', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' rise');
    cmRailOpen($page, 'rail-section-more')->click('[data-test="editor-unpublish"]');
    ($this->textShown)($page, 'Take this post off the site?');
    $page->click('[role="dialog"] button:text-is("Take it off")');

    cmWaitUntil($page, "document.querySelector('[data-test=\"editor-save\"]')?.textContent.trim() === 'Save draft'");
    $item = Content::query()->findOrFail($live->id);

    expect($item->status)->toBe('draft')->and($item->title)->toBe('rise');
});

it('leaves the missing alt text to Checks: Show goes to the image, and its card carries the mark', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    cmRailOpen($page, 'rail-checks-section');
    ($this->textShown)($page, '1 image in the body has no alt text', '[data-test="rail-check-alt"]');

    $card = "document.querySelectorAll('.teme-prose > *')[1]";

    $page->assertScript("{$card}.textContent.includes('Alt text missing')");

    $page->click('[data-test="rail-check-alt"] button:text-is("Show")');

    cmWaitUntil($page, "{$card}.classList.contains('ProseMirror-selectednode') && document.activeElement?.closest('.ProseMirror') !== null");
    $page->assertScript("(() => { const box = {$card}.getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; })()");
});

it('names the images still shown from another site in Checks, but for a site the owner leaves alone (issue 587)', function (): void {
    cmSettings(['picture_hosts' => 'cdn.example'], 'media');
    $image = fn (string $source): array => ['type' => 'image', 'attrs' => ['id' => (string) Str::ulid(), 'source' => $source, 'alt' => 'Boats']];
    app(SaveDraft::class)->execute(new SaveDraftInput($this->draft->id, 'Harbour news', docWith(
        docText('The ferry leaves the harbour at nine.'),
        $image('https://img.cdn.example/dock.jpg'),
        $image('https://pictures.example/boats.jpg'),
    ), [], Content::query()->findOrFail($this->draft->id)->working_revision_id, (string) $this->editor->id, addsOutsidePictures: true));

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));
    cmRailOpen($page, 'rail-checks-section');
    ($this->textShown)($page, '1 image isn’t in Media: it is shown from pictures.example', '[data-test="rail-check-outside"]');

    $page->click('[data-test="rail-check-outside"] button:text-is("Show")');
    cmWaitUntil($page, "document.querySelectorAll('.teme-prose > *')[2].classList.contains('ProseMirror-selectednode')");
});

it('does not redraw or move the side panel when an update lands', function (): void {
    $live = addrPublished($this->editor, 'Ferry fares');
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($live)));
    $page->type('#editor-title', ' rise');
    cmRailOpen($page, 'rail-checks-section');

    $nodes = [
        'checks' => '[data-test="rail-checks"]',
        'tags' => '[data-test="rail-terms-tag"]',
    ];

    // One element of each part of the panel, kept by reference, and where the Checks list sits.
    cmWaitUntil($page, collect($nodes)->map(fn (string $selector): string => 'document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).') !== null')->implode(' && ')." && document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->script('window.__kept = {'.collect($nodes)->map(fn (string $selector, string $name): string => $name.': document.querySelector('.json_encode($selector, JSON_THROW_ON_ERROR).')')->implode(', ').", top: document.querySelector('[data-test=\"rail-checks\"]').getBoundingClientRect().top}; true");

    $page->click('[aria-label="Post settings"] button:text-is("Update the live post")');
    ($this->textShown)($page, 'Updated.', $this->toast);

    // The same nodes are still in the page, and nothing above them grew: no remount, no jump.
    $page->assertScript('document.body.contains(window.__kept.checks) && document.body.contains(window.__kept.tags)')
        ->assertScript("window.__kept.checks === document.querySelector('[data-test=\"rail-checks\"]') && window.__kept.tags === document.querySelector('[data-test=\"rail-terms-tag\"]')")
        ->assertScript("Math.abs(document.querySelector('[data-test=\"rail-checks\"]').getBoundingClientRect().top - window.__kept.top) < 1");
});

it('passes axe with the card on screen, light and dark', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1280, 900)->navigate(($this->edit)($this->draft)));

    ($this->publish)($page);
    cmWaitUntil($page, "document.getAnimations().every((animation) => animation.playState !== 'running')");

    expect(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);
