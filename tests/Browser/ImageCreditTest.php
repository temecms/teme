<?php

declare(strict_types=1);

use App\Domain\Contents\Models\ContentAutosave;
use App\Domain\Media\Operations\Input\UpdateMediaDetailsInput;
use App\Domain\Media\Operations\UpdateMediaDetails;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// The credit under a picture in an article (issue 2013): the library's shows
// unless this use has one of its own, and a tick shows none here.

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

    // An article with one picture, which the library credits with these words, or with none.
    $this->openWith = function (?string $credit): mixed {
        $image = pageImage($this->editor, 1600, 900);
        app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput($image->id, (string) $this->editor->id, $image->title, 'Boats', $image->caption, $credit));
        $item = docSave(lifecycleDraft($this->editor, 'Harbour news'), $this->editor, docWith(docText('The festival is on.'), pageImageNode($image, '01K5Z9P2QH7N3X4C8V6B0M1T3D')));
        $edit = "/admin/content/{$item->id}/edit";

        // Warm the screen before the browser's first visit (I-638).
        $this->actingAs($this->editor)->get($edit)->assertOk();

        $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $edit));
        $page->click('.teme-prose > .node-image img');
        cmWaitUntil($page, "{$this->box} !== undefined");

        return $page;
    };

    $this->box = "Array.from(document.querySelectorAll('label')).filter((label) => label.textContent.trim() === 'Credit').map((label) => document.getElementById(label.htmlFor)).find(Boolean)";
    $this->hint = "document.getElementById({$this->box}.getAttribute('aria-describedby') ?? '')?.textContent ?? ''";
    $this->line = "document.querySelector('.teme-prose [data-slot=\"card-credit\"]')?.textContent ?? ''";
    $this->tick = '[data-test="image-hide-credit"]';
});

it('shows the library’s credit, hides it for this use with the tick, and brings it back', function (): void {
    $page = ($this->openWith)('Photo: Ada Okafor');

    $page->assertScript($this->line, 'Photo: Ada Okafor');
    $page->assertScript($this->hint, 'Leave empty to use the library\'s: “Photo: Ada Okafor”.');
    $page->assertScript("{$this->box}.disabled", false);

    $page->click($this->tick);
    cmWaitUntil($page, "({$this->line}) === ''");
    $page->assertScript("{$this->box}.disabled", true);
    $page->assertScript($this->hint, 'Readers see no credit under this picture. It stays in the library.');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]').dataset.state === 'saved' && (document.querySelector('[data-test=\"save-state\"]').dataset.savedAt ?? null) !== null");

    $saved = collect(ContentAutosave::query()->sole()->document['content'])->firstWhere('type', 'image')['attrs'];
    expect($saved['hideCredit'] ?? null)->toBeTrue();
    cmNoAccessibilityIssues($page, 3);

    $page->click($this->tick);
    cmWaitUntil($page, "({$this->line}) === 'Photo: Ada Okafor'");
    $page->assertScript("{$this->box}.disabled", false);
});

it('offers no tick for a picture the library gives no credit', function (): void {
    $page = ($this->openWith)(null);

    $page->assertScript("document.querySelector('{$this->tick}') === null");
    $page->assertScript($this->hint, '');
});
