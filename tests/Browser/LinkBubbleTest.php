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

// The link bubble: it opens right under a link, says where it goes, and offers
// Edit, Remove and Open; Ctrl K and Ctrl Shift K work from the keyboard.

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

    // A body whose word "timetable" links to $href (null for no link).
    $this->lbOpen = function (?string $href): mixed {
        $run = ['type' => 'text', 'text' => 'timetable'];

        if ($href !== null) {
            $run['marks'] = [['type' => 'link', 'attrs' => ['href' => $href]]];
        }

        $item = docSave(lifecycleDraft($this->editor, 'Harbour news'), $this->editor, docWith(['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'The ferry '],
            $run,
            ['type' => 'text', 'text' => ' changes on Monday.'],
        ]]));
        $this->item = $item;
        $edit = "/admin/content/{$item->id}/edit";
        $this->actingAs($this->editor)->get($edit)->assertOk();

        $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $edit));

        // The admin folds its sidebar as the editor opens; the bubble is placed once the page has stopped moving.
        cmWaitUntil($page, "document.getAnimations().every((animation) => animation.playState !== 'running')");

        return $page;
    };

    // Puts the caret inside, or selects, the word "timetable".
    $this->lbSelect = fn (bool $whole): string => str_replace('WHOLE', $whole ? 'true' : 'false', <<<'JS'
        (() => {
            const body = document.querySelector('.teme-prose');
            body.focus();
            const walker = document.createTreeWalker(body.children[0], NodeFilter.SHOW_TEXT);
            let text = walker.nextNode();
            while (text !== null && !text.data.includes('timetable')) {
                text = walker.nextNode();
            }
            const from = text.data.indexOf('timetable');
            const range = document.createRange();
            range.setStart(text, from + (WHOLE ? 0 : 4));
            range.setEnd(text, from + (WHOLE ? 'timetable'.length : 4));
            getSelection().removeAllRanges();
            getSelection().addRange(range);
            return true;
        })()
        JS);

    $this->lbBubble = '[data-test="link-bubble"]';

    // The bubble's rectangle against the link's, as numbers: how far below the link's bottom, and how far from its left.
    $this->lbGap = "(() => { const bubble = document.querySelector('[data-test=\"link-bubble\"]').getBoundingClientRect(); const link = document.querySelector('.teme-prose a').getBoundingClientRect(); return [Math.round(bubble.top - link.bottom), Math.round(bubble.left - link.left)]; })()";

    // Waits in the browser until a save newer than $before has landed, then gives the link on $word in the autosave.
    $this->lbSavedAt = fn (mixed $page): mixed => $page->script("document.querySelector('[data-test=\"save-state\"]').dataset.savedAt ?? null");
    $this->lbSavedLinkSince = function (mixed $page, mixed $before, string $word): ?array {
        cmWaitUntil($page, "(() => { const state = document.querySelector('[data-test=\"save-state\"]'); return state.dataset.state === 'saved' && (state.dataset.savedAt ?? null) !== ".json_encode($before, JSON_THROW_ON_ERROR).'; })()');

        foreach (ContentAutosave::query()->where('content_id', $this->item->id)->value('document')['content'][0]['content'] ?? [] as $run) {
            foreach ($run['marks'] ?? [] as $mark) {
                if ($mark['type'] === 'link' && ($run['text'] ?? '') === $word) {
                    return $mark['attrs'];
                }
            }
        }

        return null;
    };

    $this->lbSavedLink = function (): ?array {
        $runs = ContentAutosave::query()->where('content_id', $this->item->id)->value('document')['content'][0]['content'] ?? [];

        foreach ($runs as $run) {
            if (($run['text'] ?? '') === 'timetable') {
                foreach ($run['marks'] ?? [] as $mark) {
                    if ($mark['type'] === 'link') {
                        return $mark['attrs'];
                    }
                }
            }
        }

        return null;
    };
});

it('opens right under a link to this site\'s own content, naming its title and kind', function (): void {
    $page = ($this->lbOpen)("teme:content/{$this->festival->id}");
    $page->script(($this->lbSelect)(false));

    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') !== null && document.querySelector('{$this->lbBubble}').textContent.includes('Harbour festival · Post')");
    $page->assertScript("document.querySelector('{$this->lbBubble}').textContent.includes('On this site')", true);

    // Under the text, at its left edge, never at the window's corner.
    $gap = $page->script($this->lbGap);
    expect($gap[0])->toBeGreaterThanOrEqual(0)->toBeLessThan(40)
        ->and(abs($gap[1]))->toBeLessThan(8);
});

it('passes axe with the bubble and with the form open, light and dark', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    $page = ($this->lbOpen)("teme:content/{$this->festival->id}")->resize(1280, 900);
    $page->script(($this->lbSelect)(false));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}')?.textContent.includes('Harbour festival · Post')");
    cmWaitUntil($page, "document.getAnimations().every((animation) => animation.playState !== 'running')");

    expect(cmAxeViolations($page))->toBe([]);

    $page->click("{$this->lbBubble} button:text-is(\"Edit\")");
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') !== null");
    cmWaitUntil($page, "document.getAnimations().every((animation) => animation.playState !== 'running')");

    expect(cmAxeViolations($page))->toBe([]);
})->with(['light', 'dark']);

it('shows an outside address as it is, and Open goes there in a new tab', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(false));

    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}')?.textContent.includes('https://example.org/tide')");
    $page->assertScript("document.querySelector('{$this->lbBubble}').textContent.includes('Outside address')", true)
        ->assertScript("document.querySelector('{$this->lbBubble} a')?.getAttribute('href')", 'https://example.org/tide')
        ->assertScript("document.querySelector('{$this->lbBubble} a')?.getAttribute('target')", '_blank');
});

it('opens an internal link at its public page, resolved from the stored id', function (): void {
    $page = ($this->lbOpen)("teme:content/{$this->festival->id}");
    $page->script(($this->lbSelect)(false));

    // The full address: this site's origin and the item's path.
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble} a')?.href === location.origin + '/harbour-festival/'");
    $page->assertScript("document.querySelector('{$this->lbBubble} a').getAttribute('target')", '_blank');
});

it('removes the link with Remove, and with Ctrl Shift K', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(false));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') !== null");

    $page->click("{$this->lbBubble} button:text-is(\"Remove\")");
    cmWaitUntil($page, "document.querySelector('.teme-prose a') === null && document.querySelector('{$this->lbBubble}') === null");

    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(false));
    $page->keys('.teme-prose', 'Control+Shift+k');
    cmWaitUntil($page, "document.querySelector('.teme-prose a') === null");
});

it('edits where the link goes, in the same place, saying what it now links to', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(false));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') !== null");
    $before = $page->script("document.querySelector('{$this->lbBubble}').getBoundingClientRect().top");

    $page->click("{$this->lbBubble} button:text-is(\"Edit\")");
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') !== null");
    $page->assertScript("document.querySelector('[data-test=\"link-editor\"]').textContent.includes('Now links to')", true)
        ->assertScript("document.querySelector('[data-test=\"link-editor\"]').textContent.includes('https://example.org/tide')", true);
    expect(abs($page->script("document.querySelector('[data-test=\"link-editor\"]').getBoundingClientRect().top") - $before))->toBeLessThan(4);

    cmWaitUntil($page, "document.activeElement === document.querySelector('[data-test=\"link-editor\"] [data-slot=\"combobox-trigger\"]')");
    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type('festiv');
    cmWaitUntil($page, "document.querySelectorAll('[data-slot=\"combobox-item\"]').length === 1");
    $page->page()->locator(':focus')->press('ArrowDown');
    $page->page()->locator(':focus')->press('Enter');
    $before = ($this->lbSavedAt)($page);
    $page->click('[data-test="link-editor"] button:text-is("Apply")');
    cmWaitUntil($page, "document.querySelector('.teme-prose a')?.getAttribute('href') === 'teme:content/{$this->festival->id}'");

    expect(($this->lbSavedLinkSince)($page, $before, 'timetable')['href'] ?? null)->toBe("teme:content/{$this->festival->id}");
});

it('opens the form with Ctrl K at the caret, not under the toolbar button, when nothing is selected', function (): void {
    $page = ($this->lbOpen)(null);
    $page->script(($this->lbSelect)(false));
    $page->keys('.teme-prose', 'Control+k');
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') !== null");

    $page->assertScript("(() => { const caret = getSelection().getRangeAt(0).getBoundingClientRect(); const form = document.querySelector('[data-test=\"link-editor\"]').getBoundingClientRect(); const toolbar = document.querySelector('[aria-label=\"Link\"]').getBoundingClientRect(); return form.top >= caret.bottom - 2 && form.top - caret.bottom < 40 && Math.abs(form.left - caret.left) < 20 && Math.abs(form.top - toolbar.bottom) > 40; })()", true);
});

it('closes on Esc from a button in the bubble, returning focus to the text with the link still selected', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(true));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') !== null");

    // Tab from the text into the bubble: focus is on Edit, not in the text.
    $page->page()->locator(':focus')->press('Tab');
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}').contains(document.activeElement)");

    $page->page()->locator(':focus')->press('Escape');
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') === null && document.activeElement === document.querySelector('.teme-prose')");
    $page->assertScript('getSelection().toString()', 'timetable')
        ->assertScript("document.querySelector('.teme-prose a')?.getAttribute('href')", 'https://example.org/tide');
});

it('closes the form on Esc from inside it, returning focus to the text with the link still selected', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script(($this->lbSelect)(true));
    $page->keys('.teme-prose', 'Control+k');
    cmWaitUntil($page, "document.activeElement === document.querySelector('[data-test=\"link-editor\"] [data-slot=\"combobox-trigger\"]')");

    $page->page()->locator(':focus')->press('Escape');
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') === null && document.querySelector('{$this->lbBubble}') === null && document.activeElement === document.querySelector('.teme-prose')");
    $page->assertScript('getSelection().toString()', 'timetable');
});

it('writes a link at the caret with Ctrl K when nothing is selected, keeping the target\'s id', function (): void {
    $page = ($this->lbOpen)(null);
    $page->script(($this->lbSelect)(false));
    $page->keys('.teme-prose', 'Control+k');
    cmWaitUntil($page, "document.activeElement === document.querySelector('[data-test=\"link-editor\"] [data-slot=\"combobox-trigger\"]')");

    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type('festiv');
    cmWaitUntil($page, "document.querySelectorAll('[data-slot=\"combobox-item\"]').length === 1");
    $page->page()->locator(':focus')->press('ArrowDown');
    $page->page()->locator(':focus')->press('Enter');
    $before = ($this->lbSavedAt)($page);
    $page->click('[data-test="link-editor"] button:text-is("Apply")');

    cmWaitUntil($page, "document.querySelector('.teme-prose a')?.textContent === 'Harbour festival'");
    $page->assertScript("document.querySelector('.teme-prose a').getAttribute('href')", "teme:content/{$this->festival->id}");

    expect(($this->lbSavedLinkSince)($page, $before, 'Harbour festival')['href'] ?? null)->toBe("teme:content/{$this->festival->id}");
});

it('keeps the selection when the Link menu opens, so the link lands on the selected word', function (): void {
    $page = ($this->lbOpen)(null);
    $page->script(($this->lbSelect)(true));
    $page->click('[aria-label="Link"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') !== null");
    cmWaitUntil($page, "document.activeElement === document.querySelector('[data-test=\"link-editor\"] [data-slot=\"combobox-trigger\"]')");

    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type('example.org/tide');
    cmWaitUntil($page, "document.querySelectorAll('[data-slot=\"combobox-item\"]').length > 0");
    $page->page()->locator(':focus')->press('ArrowDown');
    $page->page()->locator(':focus')->press('Enter');
    $page->click('[data-test="link-editor"] button:text-is("Apply")');

    cmWaitUntil($page, "document.querySelector('.teme-prose a')?.textContent === 'timetable'");
});

it('opens a link to this site\'s content in a new tab without choosing it again (issue 1654)', function (): void {
    $page = ($this->lbOpen)("teme:content/{$this->festival->id}");
    $page->script(($this->lbSelect)(false));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}')?.textContent.includes('Harbour festival')");
    $page->click("{$this->lbBubble} button:text-is(\"Edit\")");
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') !== null");
    $page->assertScript("Array.from(document.querySelectorAll('[data-test=\"link-editor\"] button')).find((button) => button.textContent === 'Apply').disabled", true);

    $before = ($this->lbSavedAt)($page);
    $page->click('[data-test="link-editor"] [role="checkbox"]');
    $page->click('[data-test="link-editor"] button:text-is("Apply")');
    cmWaitUntil($page, "document.querySelector('.teme-prose a')?.getAttribute('target') === '_blank'");

    expect(($this->lbSavedLinkSince)($page, $before, 'timetable'))->toMatchArray(['href' => "teme:content/{$this->festival->id}", 'target' => '_blank']);
});

it('shows on a link clicked after Esc closed the form in plain text, and stays shut on the link Esc closed it on (issue 1656)', function (): void {
    $page = ($this->lbOpen)('https://example.org/tide');
    $page->script("(() => { const body = document.querySelector('.teme-prose'); body.focus(); getSelection().collapse(body.children[0].firstChild, 2); })()");
    $page->keys('.teme-prose', 'Control+k');
    cmWaitUntil($page, "document.activeElement === document.querySelector('[data-test=\"link-editor\"] [data-slot=\"combobox-trigger\"]')");
    $page->page()->locator(':focus')->press('Escape');
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-editor\"]') === null && document.activeElement === document.querySelector('.teme-prose')");

    $page->script(($this->lbSelect)(false));
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') !== null");

    $page->keys('.teme-prose', 'Escape');
    cmWaitUntil($page, "document.querySelector('{$this->lbBubble}') === null");
    $page->keys('.teme-prose', 'ArrowRight');
    $page->wait(0.5);
    $page->assertScript("document.querySelector('{$this->lbBubble}')", null);
});
