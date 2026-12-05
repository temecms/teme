<?php

declare(strict_types=1);

use App\Domain\Contents\Models\ContentAutosave;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// An image that links somewhere (issue 12): the image card's own Link opens
// the text links' box, with a sponsored tick under it, and a chip on the
// image says where it goes.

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
    $this->festival = addrPublished($this->editor, 'Harbour festival');
    $this->image = pageImage($this->editor, 1600, 900);
    $this->card = pageImageNode($this->image, '01K5Z9P2QH7N3X4C8V6B0M1T3D');
    $this->item = docSave(lifecycleDraft($this->editor, 'Harbour news'), $this->editor, docWith(docText('The festival is on.'), $this->card));
    $this->edit = "/admin/content/{$this->item->id}/edit";

    $this->ilPanel = '[data-test="link-editor"]';
    $this->ilTrigger = '[data-test="link-editor"] [data-slot="combobox-trigger"]';
    $this->ilOptions = "Array.from(document.querySelectorAll('[data-slot=\"combobox-item\"]'), (item) => item.querySelector('.truncate').textContent)";

    // The image card's attributes in this person's autosave.
    $this->ilSaved = fn (): array => collect(ContentAutosave::query()->where('content_id', $this->item->id)->value('document')['content'] ?? [])->firstWhere('type', 'image')['attrs'] ?? [];
    $this->ilSavedAt = fn (mixed $page): mixed => $page->script("document.querySelector('[data-test=\"save-state\"]').dataset.savedAt ?? null");
    $this->ilSavedSince = fn (mixed $page, mixed $before): mixed => cmWaitUntil($page, "(() => { const state = document.querySelector('[data-test=\"save-state\"]'); return state.dataset.state === 'saved' && (state.dataset.savedAt ?? null) !== ".json_encode($before, JSON_THROW_ON_ERROR).'; })()');

    // Selects the image card, and opens its Link once the box has settled.
    $this->ilOpen = function (mixed $page): void {
        $page->click('.teme-prose > .node-image img');
        cmWaitUntil($page, "document.querySelector('[data-test=\"image-link-button\"]') !== null");
        $page->click('[data-test="image-link-button"]');
        cmWaitUntil($page, "(() => { const box = document.querySelector('{$this->ilPanel}')?.closest('[data-slot=\"popover-content\"]'); return box !== null && box !== undefined && box.getAnimations().length === 0; })()");
    };

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

it('links an image to an article by its id from the card’s own Link, ticks it sponsored, and shows where it goes', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $before = ($this->ilSavedAt)($page);

    ($this->ilOpen)($page);
    cmWaitUntil($page, "document.activeElement === document.querySelector('{$this->ilTrigger}')");
    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type('festiv');
    cmWaitUntil($page, "{$this->ilOptions}.join() === 'Harbour festival'");
    $page->page()->locator(':focus')->press('ArrowDown');
    $page->page()->locator(':focus')->press('Enter');
    cmWaitUntil($page, "document.querySelector('{$this->ilTrigger}').textContent.includes('Harbour festival')");

    $page->click('[data-test="image-link-sponsored"]');
    $page->click('[data-test="link-editor"] button:text-is("Apply")');
    cmWaitUntil($page, "document.querySelector('{$this->ilPanel}') === null");
    cmWaitUntil($page, "document.querySelector('[data-test=\"image-link-chip\"]')?.textContent === 'Links to Harbour festival · Sponsored'");
    ($this->ilSavedSince)($page, $before);

    $saved = ($this->ilSaved)();

    expect($saved['href'] ?? null)->toBe("teme:content/{$this->festival->id}")
        ->and($saved['sponsored'] ?? null)->toBeTrue()
        ->and(json_encode($saved))->not->toContain('http');
});

it('turns this site’s own address into an id, and Remove link clears the link and its tick', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $before = ($this->ilSavedAt)($page);
    $address = $page->script('window.location.origin').'/'.ltrim((string) addrCurrent('content', $this->festival->id), '/');

    ($this->ilOpen)($page);
    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type($address);
    cmWaitUntil($page, "{$this->ilOptions}[0]?.startsWith('Link to “')");
    $page->page()->locator(':focus')->press('ArrowDown');
    $page->page()->locator(':focus')->press('Enter');
    $page->click('[data-test="image-link-sponsored"]');
    $page->click('[data-test="link-editor"] button:text-is("Apply")');
    cmWaitUntil($page, "document.querySelector('{$this->ilPanel}') === null");
    ($this->ilSavedSince)($page, $before);

    expect(($this->ilSaved)()['href'] ?? null)->toBe("teme:content/{$this->festival->id}");

    $before = ($this->ilSavedAt)($page);
    ($this->ilOpen)($page);
    $page->click('[data-test="link-editor"] button:text-is("Remove link")');
    cmWaitUntil($page, "document.querySelector('{$this->ilPanel}') === null && document.querySelector('[data-test=\"image-link-chip\"]') === null");
    ($this->ilSavedSince)($page, $before);

    expect(($this->ilSaved)())->toMatchArray(['href' => null, 'sponsored' => false]);
});

it('keeps the sponsored tick until Apply: ticked and then cancelled, nothing is stored', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));

    ($this->ilOpen)($page);
    $page->click('[data-test="image-link-sponsored"]');
    $page->assertScript("document.querySelector('[data-test=\"image-link-sponsored\"]').getAttribute('data-state')", 'checked');
    $page->page()->locator(':focus')->press('Escape');
    cmWaitUntil($page, "document.querySelector('{$this->ilPanel}') === null");

    // Typing elsewhere makes the next save, which would carry a stray tick.
    $before = ($this->ilSavedAt)($page);
    $page->click('.teme-prose > p:first-child');
    $page->keys('.teme-prose > p:first-child', 'End');
    $page->keys('.teme-prose > p:first-child', '!');
    ($this->ilSavedSince)($page, $before);

    expect(($this->ilSaved)()['sponsored'] ?? false)->toBeFalse()
        ->and(($this->ilSaved)()['href'] ?? null)->toBeNull();
    $page->assertScript("document.querySelector('[data-test=\"image-link-chip\"]') === null");

    // Opened again, the tick is clear.
    ($this->ilOpen)($page);
    $page->assertScript("document.querySelector('[data-test=\"image-link-sponsored\"]').getAttribute('data-state')", 'unchecked');
});

it('passes axe on the card with its link box open, in both schemes', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    docSave($this->item, $this->editor, docWith(docText('The festival is on.'), [...$this->card, 'attrs' => [...$this->card['attrs'], 'href' => 'https://shop.example.com/boats', 'sponsored' => true]]));

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    cmWaitUntil($page, "document.querySelector('[data-test=\"image-link-chip\"]')?.textContent === 'Links to shop.example.com · Sponsored'");

    ($this->ilOpen)($page);
    $page->assertScript("document.querySelector('{$this->ilTrigger}').textContent.includes('https://shop.example.com/boats')")
        ->assertNoAccessibilityIssues(3);
})->with(['light', 'dark']);
