<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Harbour news');
    $this->edit = "/admin/content/{$this->post->id}/edit";
    $this->actingAs($this->editor)->get($this->edit)->assertOk();

    // The editor on this post, with these blocks in it.
    $this->openWith = function (array ...$blocks): mixed {
        docSave($this->post, $this->editor, docWith(...$blocks));

        return cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    };

    // The requests to an address with this in it get no answer, until window.back() is called.
    $this->unreachable = fn (mixed $page, string $part): mixed => $page->script("(() => { const { open, send } = XMLHttpRequest.prototype; window.lost = 0; window.back = () => { Object.assign(XMLHttpRequest.prototype, { open, send }); }; XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.to = String(url); return open.call(this, method, url, ...rest); }; XMLHttpRequest.prototype.send = function (...body) { if (! this.to.includes('{$part}')) { return send.apply(this, body); } window.lost += 1; setTimeout(() => this.dispatchEvent(new Event('error')), 10); }; })()");

    // The state the save line is in.
    $this->state = "document.querySelector('[data-test=\"save-state\"]')?.dataset.state";
});

afterEach(fn () => pest()->browser()->timeout(5_000));

it('says that a save didn’t go through when the connection is lost (issue 1528)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    $page->click('.ProseMirror')->type('.ProseMirror', 'Ferries');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved' && document.querySelector('[data-test=\"save-state\"]')?.dataset.savedAt !== undefined");
    $before = Content::query()->findOrFail($this->post->id)->working_revision_id;

    $page->script("XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }");
    $page->click('[aria-label="Post settings"] button:text-is("Save draft")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'refused'");

    expect(Content::query()->findOrFail($this->post->id)->working_revision_id)->toBe($before);
});

it('keeps the cursor in the tag field, so tags are typed one after another (issue 1533)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    $field = '[data-test="rail-terms-tag"] input';
    $page->script("(() => { const input = document.querySelector('{$field}'); input?.scrollIntoView(); input?.focus(); })()");
    $page->type($field, 'Ferries')->keys($field, 'Enter');
    cmWaitUntil($page, "document.querySelector('[data-test=\"rail-terms-tag\"]').innerText.includes('Ferries') && document.querySelector('{$field}').value === ''");
    $page->assertScript("document.activeElement === document.querySelector('{$field}')", true);
});

it('saves with Ctrl S while Caps Lock is on (issue 1634)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    $page->click('.ProseMirror')->type('.ProseMirror', 'Ferries');
    cmWaitUntil($page, "{$this->state} === 'saved'");
    $before = Content::query()->findOrFail($this->post->id)->working_revision_id;

    // Caps Lock gives a capital with no Shift held.
    $page->script("window.dispatchEvent(new KeyboardEvent('keydown', { key: 'S', ctrlKey: true, bubbles: true, cancelable: true }))");

    for ($waited = 0; $waited < 50 && Content::query()->findOrFail($this->post->id)->working_revision_id === $before; $waited++) {
        $page->wait(0.1);
    }

    expect(Content::query()->findOrFail($this->post->id)->working_revision_id)->not->toBe($before);
});

it('keeps a heading’s quote when Quote is chosen as its block type (issue 1664)', function (): void {
    $page = ($this->openWith)(['type' => 'blockquote', 'content' => [['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Tides']]]]]);

    $page->click('.teme-prose blockquote h2');
    $page->click('button[aria-label="Block type"]');
    $page->click('[role="option"]:has-text("Quote")');
    cmWaitUntil($page, "document.querySelector('.teme-prose h2') === null");

    $page->assertScript("document.querySelector('.teme-prose blockquote p')?.textContent", 'Tides');
});

it('copies lines, lists and table cells apart when someone else changed the article (issue 1669)', function (): void {
    pest()->browser()->timeout(15_000);
    $text = fn (string $words): array => ['type' => 'text', 'text' => $words];
    $line = fn (string $words): array => ['type' => 'paragraph', 'content' => [$text($words)]];
    $page = ($this->openWith)(
        ['type' => 'paragraph', 'content' => [$text('One'), ['type' => 'hardBreak'], $text('Two')]],
        ['type' => 'bulletList', 'content' => [
            ['type' => 'listItem', 'content' => [$line('Boats'), ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [$line('Ferries')]]]]]],
        ]],
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [['type' => 'tableCell', 'content' => [$line('Cell A')]], ['type' => 'tableCell', 'content' => [$line('Cell B')]]]]]],
    );
    $page->script("Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (words) => { window.copied = words; } } })");

    // Someone else saves the article, so this person's next save is refused.
    docSave($this->post->refresh(), User::factory()->create()->assignRole('editor'), docWith(docText('Theirs.')));
    $page->type('#editor-title', 'Harbour tides');
    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]')?.innerText.includes('Someone else changed this post')");
    $page->click('[role="dialog"] button:text-is("Copy my text")');
    cmWaitUntil($page, 'window.copied !== undefined');

    expect($page->script('window.copied'))->toBe("Harbour tides\n\nOne\nTwo\n\nBoats\nFerries\n\nCell A\tCell B");
});

it('asks again where a link leads after one request that failed (issue 1666)', function (): void {
    $target = addrPublished($this->editor, 'Ferry fares');
    $page = ($this->openWith)(
        docText('No link here.'),
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'fares', 'marks' => [['type' => 'link', 'attrs' => ['href' => "teme:content/{$target->id}"]]]]]],
    );
    $bubble = "(document.querySelector('[data-test=\"link-bubble-target\"]')?.textContent ?? '')";

    ($this->unreachable)($page, 'link-summary');
    $page->click('.teme-prose a');
    cmWaitUntil($page, "{$bubble} === 'Its title couldn’t be loaded just now'");

    $page->script('window.back()');
    $page->click('.teme-prose p:first-of-type');
    cmWaitUntil($page, "document.querySelector('[data-test=\"link-bubble\"]') === null || document.querySelector('[data-test=\"link-bubble\"]').offsetParent === null");
    $page->click('.teme-prose a');
    cmWaitUntil($page, "{$bubble} === 'Ferry fares · Post'");
});

it('shows the link choices for the words typed last when an earlier answer comes after them (issue 1665)', function (): void {
    addrPublished($this->editor, 'Dog walking');
    addrPublished($this->editor, 'Dog food');
    $page = ($this->openWith)(docText('The ferry timetable.'));
    // The first words' answer is held back until after the second's.
    $page->script("(() => { const { open, send } = XMLHttpRequest.prototype; window.late = 0; XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.to = String(url); return open.call(this, method, url, ...rest); }; XMLHttpRequest.prototype.send = function (...body) { if (! this.to.endsWith('link-choices?q=dog')) { return send.apply(this, body); } setTimeout(() => { this.addEventListener('loadend', () => { window.late += 1; }); send.apply(this, body); }, 1500); }; })()");

    $page->click('.teme-prose')->keys('.teme-prose', 'Control+k');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-trigger'");
    $page->page()->locator(':focus')->press('ArrowDown');
    cmWaitUntil($page, "document.activeElement?.getAttribute('data-slot') === 'combobox-input'");
    $page->page()->locator(':focus')->type('dog');
    $page->wait(0.5);
    $page->page()->locator(':focus')->type(' food');
    $options = "Array.from(document.querySelectorAll('[data-slot=\"combobox-item\"]'), (item) => item.querySelector('.truncate').textContent).join()";
    cmWaitUntil($page, "{$options} === 'Dog food'");
    cmWaitUntil($page, 'window.late === 1');
    $page->wait(0.3)->assertScript($options, 'Dog food');
});

it('offers to load a chosen picture again when its details didn’t arrive, and never calls it gone (issue 1667)', function (): void {
    $this->actingAs($this->editor);
    pageImage($this->editor, 1200, 630);
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));

    ($this->unreachable)($page, 'card-media');
    $page->click('#editor-featured-choose');
    $page->click('[role="dialog"] [role="option"]')
        ->click('[data-test="media-modal-use"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"featured-strip\"]')?.innerText.includes('This image couldn’t be loaded just now.')");
    $page->assertDontSee('no longer in the library');

    $page->script('window.back()');
    $page->click('[data-test="featured-strip"] button:text-is("Try again")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"featured-strip\"] img') !== null");
    cmNoJavaScriptErrors($page);
});

it('stays saved when only the timed revision after a save gets no answer (issue 1668)', function (): void {
    // Every autosave is followed by a revision.
    config(['editor.checkpoint_after_minutes' => 0]);
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));

    ($this->unreachable)($page, '/checkpoint');
    $page->click('.ProseMirror')->type('.ProseMirror', 'Ferries');
    cmWaitUntil($page, 'window.lost > 0');
    $page->wait(0.3)->assertScript($this->state, 'saved');
});

it('warns of a link in an FAQ answer or a step that readers can’t reach, and Show goes to its card (issue 1674)', function (string $card): void {
    $hidden = lifecycleDraft($this->editor, 'Not out yet');
    $prose = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Here', 'marks' => [['type' => 'link', 'attrs' => ['href' => "teme:content/{$hidden->id}"]]]]]]]];
    $id = (string) Str::ulid();
    $page = ($this->openWith)(docText('Read on.'), $card === 'faq'
        ? ['type' => 'faq', 'attrs' => ['id' => $id, 'items' => [['id' => (string) Str::ulid(), 'question' => 'Where?', 'answer' => $prose]]]]
        : ['type' => 'steps', 'attrs' => ['id' => $id, 'steps' => [['id' => (string) Str::ulid(), 'title' => 'Go', 'body' => $prose]]]]);

    cmRailOpen($page, 'rail-checks-section');
    cmWaitUntil($page, "document.querySelector('[data-test=\"rail-check-links\"]')?.innerText.includes('Not out yet')");
    $page->click('[data-test="rail-check-links"] button:text-is("Show")');
    cmWaitUntil($page, "document.querySelectorAll('.teme-prose > *')[1].classList.contains('ProseMirror-selectednode')");
})->with(['faq', 'steps']);

it('scrolls the page and keeps the number when the wheel turns over a number box (issue 1885)', function (): void {
    $page = cmOpenSearch(cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit)));
    $page->click('#editor-advanced');
    $page->type('#editor-max-snippet', '3');
    $page->assertScript('document.activeElement.id', 'editor-max-snippet');

    // The browser changes the number only of the box the person is in, so the box is let go as the wheel turns.
    $page->script("document.getElementById('editor-max-snippet').dispatchEvent(new WheelEvent('wheel', { deltaY: 100, bubbles: true, cancelable: true }))");
    $page->assertScript("document.activeElement.id === 'editor-max-snippet'", false)
        ->assertValue('#editor-max-snippet', '3');
});
