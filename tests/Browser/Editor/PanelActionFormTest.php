<?php

declare(strict_types=1);

use App\Domain\Jobs\JobState;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Editor\PanelView;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Feature/Plugins/Editor/Linkfinder.php';

uses(RefreshDatabase::class);

// A panel action form prefilled with the plugin's saved values, while its job runs and the panel asks again every 5 seconds.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // The job waits, so its progress shows.
    Queue::fake();
    linkfinderEnabled();

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->post = docSave(lifecycleDraft($this->editor, 'Pruning roses'), $this->editor, docWith(docText('Prune in winter, then think about feeding.')));
    $this->edit = "/admin/content/{$this->post->id}/edit";

    // The saved focus, saved a day ago, so the form shows where it came from.
    Linkfinder::$view = fn (): PanelView => new PanelView(
        status: '2 links found',
        tone: 'ok',
        saved: ['note' => 'Prune roses in late winter.'],
        savedAt: new DateTimeImmutable('2026-12-02T09:00:00Z'),
    );

    $this->panel = '[data-test="plugin-panel"]';
    $this->focus = '[data-test="panel-field-note"]';

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('keeps what is typed in a prefilled field while a job runs and the panel asks again, and restores the saved message on request', function (): void {
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 links found') === true");

    // A job starts from the Find links action, and is running: the panel asks again every 5 seconds.
    $page->click('[data-test="panel-action-find"] button:text-is("Find links")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('Waiting for a free worker') === true");
    DB::table('tracked_jobs')->update(['state' => JobState::Running->value, 'done' => 2, 'total' => 5]);
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 of 5') === true");

    // The prefilled field shows the saved focus; the person types after it.
    $page->assertValue($this->focus, 'Prune roses in late winter.');
    $page->page()->locator($this->focus)->press('End');
    $page->page()->locator($this->focus)->type(' Thanks.');
    $page->assertValue($this->focus, 'Prune roses in late winter. Thanks.');

    // Two refreshes pass while the job still runs.
    sleep(11);

    $page->assertValue($this->focus, 'Prune roses in late winter. Thanks.')
        ->assertSeeIn('[data-test="panel-action-pick"]', 'You changed it');

    // Use the saved message puts the saved text back.
    $page->click('[data-test="panel-action-pick"] button:text-is("Use the saved message")');
    $page->assertValue($this->focus, 'Prune roses in late winter.');
});

it('takes 1.05 in a number field, typed one key at a time (issue 1672)', function (): void {
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"panel-field-most\"]') !== null");

    $most = '[data-test="panel-field-most"]';
    $page->page()->locator($most)->press('Control+a');

    foreach (['1', '.', '0', '5'] as $key) {
        $page->page()->locator($most)->press($key);
    }

    $page->assertValue($most, '1.05')
        ->assertScript("document.querySelector('{$most}').validity.valid", true);
});

it('draws the post picker of a panel action as a list in the flow of the rail, not in a popover, and shows the chosen post by its title', function (): void {
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 links found') === true");

    // The list is there without a click, and no popover opens over the rail.
    $page->assertPresent('[data-test="items-picker-post"] [data-slot="combobox-inline"]')
        ->assertScript('document.querySelector(\'[data-test="items-picker-post"] [data-slot="combobox-trigger"]\') === null', true);

    // The picker has its field's label, linked to the list's own input.
    $page->assertScript('Array.from(document.querySelectorAll(\'[data-test="panel-action-pick"] label\')).some((label) => label.textContent.trim() === "Post" && label.htmlFor !== "" && document.getElementById(label.htmlFor)?.closest(\'[data-test="items-picker-post"]\') !== null)', true);

    // The field's hint stays under the picker.
    // The empty list says the same words inside a longer sentence, so the hint is found as a paragraph of its own.
    $page->assertScript("[...document.querySelectorAll('[data-test=\"items-picker-post\"] p')].some((p) => p.textContent.trim() === 'Only posts and pages you can open are listed.')", true);

    $page->type('[data-test="items-picker-post"] input', 'Pruning');
    cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="items-picker-post"] [role="option"]\').length > 0');
    $page->assertScript('document.querySelector(\'[data-radix-popper-content-wrapper]\') === null', true);

    $page->click('[data-test="items-picker-post"] [role="option"]:has-text("Pruning roses")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="items-picker-post"] [data-slot="combobox-chosen"]\')?.textContent.includes("Pruning roses") === true');

    cmNoJavaScriptErrors($page);
});

it('says nothing about a saved message above fields that start from defaults, or that have no values', function (): void {
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    // Saved values without a date are defaults, not something saved for this article.
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '2 links found', tone: 'ok', saved: ['note' => 'Site-wide default.']);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 links found') === true");

    $page->assertValue($this->focus, 'Site-wide default.')
        ->assertDontSeeIn($this->panel, 'no saved message')
        ->assertDontSeeIn($this->panel, 'Nothing saved');

    // No saved values at all.
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '3 links found', tone: 'ok');

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('3 links found') === true");

    $page->assertDontSeeIn($this->panel, 'no saved message');
});
