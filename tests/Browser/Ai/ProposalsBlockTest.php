<?php

/**
 * The approval block core draws for a plugin's AI proposals, on a plugin's own
 * page in a real browser (issue 976): the change beside what the item holds,
 * Use, Discard, a change that went out of date, one the person may no longer
 * make, and the block's accessibility in both schemes and on a phone.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Ai\Agent\PendingProposal;
use App\Domain\Ai\Agent\ToolCallRecord;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (PluginOwnPageTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);

    // The fixture's first page asks core to draw the approval block beside its own part.
    $manifest = PluginFixtures::manifest('adminpage');
    $manifest['contributes']['pages'][0]['proposals'] = true;
    $folder = PluginFixtures::copy('adminpage', ['contributes' => $manifest['contributes']]);
    PluginFixtures::use($folder);
    PluginFixtures::installed(['tests/adminpage' => $folder]);

    $plugin = app(PluginRegistry::class)->find('tests/adminpage');
    app(EnablePlugin::class)->execute(new EnablePluginInput(
        'tests/adminpage',
        $plugin?->manifest?->version() ?? '1.0.0',
        $plugin?->manifest?->capabilities() ?? [],
        $plugin?->manifest?->hosts() ?? [],
        $plugin?->manifest?->hooks() ?? [],
        null,
    ));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->item = aiDraft($this->admin, 'The harbour opens at nine.');

    // A run of the plugin that proposed a new title for the item; returns the proposal's ID.
    $this->propose = function (string $title = 'Harbour opening times'): string {
        $id = strtolower((string) Str::ulid());
        $base = ContentRevision::query()->findOrFail($this->item->working_revision_id);

        actvRow($this->admin, [
            'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
            'plugin' => 'adminpage', 'rounds' => 2, 'stop' => 'finished',
            'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $this->item->id, null, null, $id)],
            'proposals' => [new PendingProposal($id, 'change', $this->item->type, $this->item->id, (string) $this->item->working_revision_id, ['title' => $title, 'document' => (array) $base->document, 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => $title, 'parts' => ['title'], 'words' => 3])],
        ]);

        return $id;
    };
    $this->state = fn (string $id): string => (string) DB::table('ai_proposals')->where('id', $id)->value('state');
    $this->open = function (int $width = 1440): mixed {
        $page = cmSignIn($this->admin)->resize($width, 900)->navigate('/admin/plugin/adminpage/page/jobs');
        cmWaitUntil($page, 'document.querySelector(\'[data-test="proposals-block"]\') !== null && document.querySelector(\'[data-test="proposals-skeleton"]\') === null');

        return $page;
    };
});

afterEach(fn () => PluginFixtures::forget());

it('draws the plugin\'s part and core\'s part side by side, and shows the change before it is used', function (): void {
    ($this->propose)();

    $page = ($this->open)();

    $page->assertSee('tests/adminpage draws this part')
        ->assertSee('Teme draws this part')
        ->assertSee('Proposals')
        ->assertSee('1 waiting')
        ->assertSee('Waiting for you')
        ->assertSee('Harbour opening times')
        ->assertSee('Written by AI, through tests/adminpage, for you')
        ->assertSee('A proposal changes nothing until you use it. It waits here for 7 days, then Teme discards it.');
});

it('shows the text a change would make beside what the item holds, before it is used', function (): void {
    $id = strtolower((string) Str::ulid());
    $base = ContentRevision::query()->findOrFail($this->item->working_revision_id);

    actvRow($this->admin, [
        'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
        'plugin' => 'adminpage', 'rounds' => 1, 'stop' => 'finished',
        'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $this->item->id, null, null, $id)],
        'proposals' => [new PendingProposal($id, 'change', $this->item->type, $this->item->id, (string) $this->item->working_revision_id, ['title' => (string) $this->item->title, 'document' => docWith(docText('The harbour opens at ten.')), 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => (string) $this->item->title, 'parts' => ['text'], 'words' => 5])],
    ]);

    $page = ($this->open)();

    $page->assertSee('Text changes');

    expect($page->script('() => document.querySelector(\'[data-test="proposal-text"] del\')?.innerText'))->toBe('nine.')
        ->and($page->script('() => document.querySelector(\'[data-test="proposal-text"] ins\')?.innerText'))->toBe('ten.')
        ->and(($this->state)($id))->toBe('waiting');
});

it('shows only the paragraph a change inserts in the middle, not every one after it', function (): void {
    $item = docSave($this->item, $this->admin, docWith(docText('The harbour opens at nine.'), docText('Boats leave at noon.'), docText('Tea is at four.')));
    $id = strtolower((string) Str::ulid());
    $base = ContentRevision::query()->findOrFail($item->working_revision_id);

    actvRow($this->admin, [
        'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
        'plugin' => 'adminpage', 'rounds' => 1, 'stop' => 'finished',
        'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $item->id, null, null, $id)],
        'proposals' => [new PendingProposal($id, 'change', $item->type, $item->id, (string) $item->working_revision_id, ['title' => (string) $item->title, 'document' => docWith(docText('The harbour opens at nine.'), docText('Bring a coat.'), docText('Boats leave at noon.'), docText('Tea is at four.')), 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => (string) $item->title, 'parts' => ['text'], 'words' => 3])],
    ]);

    $page = ($this->open)();

    $page->assertSee('Text changes');

    expect($page->script('() => document.querySelectorAll(\'[data-test="proposal-text"]\').length'))->toBe(1)
        ->and($page->script('() => document.querySelector(\'[data-test="proposal-text"]\')?.innerText'))->toContain('Bring a coat.')
        ->and($page->script('() => document.querySelector(\'[data-test="proposal-text"]\')?.innerText'))->not->toContain('Boats');
});

it('saves a change as a new revision when it is used', function (): void {
    $id = ($this->propose)();

    $page = ($this->open)();
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Used")');

    expect(($this->state)($id))->toBe('used')
        ->and(Content::query()->findOrFail($this->item->id)->title)->toBe('Harbour opening times');
});

it('links a used change to the item\'s history, and the link opens the History pane', function (): void {
    ($this->propose)();

    $page = ($this->open)();
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-used-history"]\') !== null');

    $page->assertSee('Open the post')
        ->assertSee('In its history');

    cmClick($page, '[data-test="proposal-used-history"]');
    cmEditorSettled($page);
    cmWaitUntil($page, 'document.body.innerText.includes("Compare with the version before")');

    $page->assertPathIs("/admin/content/{$this->item->id}/edit")
        ->assertSee('Compare with the version before');

    cmWaitUntil($page, "!window.location.search.includes('history')");
});

it('puts a proposal aside after the Undo window, and Undo keeps it waiting', function (): void {
    $kept = ($this->propose)();
    $page = ($this->open)();

    $page->click('[data-test="proposal-discard"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Proposal discarded.")');
    $page->click('text="Undo"');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal"]\') !== null');

    expect(($this->state)($kept))->toBe('waiting');

    $page->click('[data-test="proposal-discard"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Proposal discarded.")');
    // The pointer over the message keeps it: it goes all the same once the discard is sent (issue 1646).
    $page->hover('[data-test="flash-toast"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Discarded")');
    cmWaitUntil($page, '!document.body.innerText.includes("Proposal discarded.")');

    expect(($this->state)($kept))->toBe('discarded');
});

it('says so when the connection drops, and leaves the proposal to be used again (issue 1647)', function (): void {
    $id = ($this->propose)();
    $page = ($this->open)();

    $page->script("(() => { const send = XMLHttpRequest.prototype.send; window.back = () => { XMLHttpRequest.prototype.send = send; }; XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }; })()");
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.body.innerText.includes("Teme couldn’t reach the server.") && document.querySelector(\'[data-test="proposal-use"]\')?.disabled === false');
    expect(($this->state)($id))->toBe('waiting');

    $page->script('window.back()');
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Used")');
});

it('takes a used change back with Undo, restoring the item and saying so on the card', function (): void {
    $before = Content::query()->findOrFail($this->item->id)->title;
    $id = ($this->propose)();

    $page = ($this->open)();
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-state"]\')?.innerText.includes("Used")');
    $page->click('text="Undo"');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-used"]\')?.innerText.includes("undone")');

    expect(Content::query()->findOrFail($this->item->id)->title)->toBe($before)
        ->and(($this->state)($id))->toBe('used');
});

it('warns when the item was saved since, names who saved it, and offers no Use', function (): void {
    $id = ($this->propose)();
    $other = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    docSave($this->item, $other, docWith(docText('Meanwhile.')));

    $page = ($this->open)();

    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-out-of-date"]\') !== null');
    $page->assertSee('Out of date')
        ->assertSee('Eze Editor')
        ->assertDontSee('Make the draft');

    expect(($this->state)($id))->toBe('waiting')
        ->and((int) $page->script('() => document.querySelectorAll(\'[data-test="proposal-use"]\').length'))->toBe(0);
});

it('says so, and changes nothing, when the person may not make the change', function (): void {
    // An author who may open the plugin's page but not edit what an editor wrote.
    $author = User::factory()->create(['name' => 'Ayo Author'])->assignRole('author');
    $author->givePermissionTo('plugins.manage');
    $theirs = aiDraft($this->admin, 'Not theirs.');
    $id = strtolower((string) Str::ulid());
    $base = ContentRevision::query()->findOrFail($theirs->working_revision_id);

    actvRow($author, [
        'subjectType' => AiSubjectType::None, 'subjectId' => null, 'outcome' => AiOutcome::Answered, 'variant' => null, 'task' => 'assist',
        'plugin' => 'adminpage', 'rounds' => 1, 'stop' => 'finished',
        'toolCalls' => [new ToolCallRecord(1, 1, 'content.propose_change', 'proposed', $theirs->id, null, null, $id)],
        'proposals' => [new PendingProposal($id, 'change', $theirs->type, $theirs->id, (string) $theirs->working_revision_id, ['title' => 'Taken over', 'document' => (array) $base->document, 'fields' => (array) $base->fields, 'terms' => (array) $base->terms], ['title' => 'Taken over', 'parts' => ['title'], 'words' => 2])],
    ]);

    $page = cmSignIn($author)->resize(1440, 900)->navigate('/admin/plugin/adminpage/page/jobs');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-use"]\') !== null');
    $page->click('[data-test="proposal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="proposal-denied"]\') !== null');
    $page->assertSee('Not permitted');

    expect(($this->state)($id))->toBe('denied')
        ->and(Content::query()->findOrFail($theirs->id)->title)->toBe($theirs->title);
});

it('passes axe in the light and dark schemes, and at 375 pixels', function (string $scheme, int $width): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    ($this->propose)();

    $page = ($this->open)($width);
    $page->assertSee('Waiting for you');
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0)
        ->and((int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
})->with([['light', 1440], ['dark', 1440], ['light', 375]]);
