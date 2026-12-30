<?php

declare(strict_types=1);

use App\Domain\Ai\AiSettings;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Jobs\JobState;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Editor\PanelView;
use Teme\Contracts\Editor\SuggestedChange;
use Teme\Contracts\Editor\Suggestion;
use Teme\Contracts\Editor\SuggestionAnswer;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Feature/Plugins/Editor/Linkfinder.php';

uses(RefreshDatabase::class);

// A plugin's panel in the editor:
// Link Finder, which works on the article being edited, pinned to the bar,
// asked for links, and its suggestions used or discarded by the person.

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

    // The panel's job waits, so its progress shows.
    Queue::fake();
    linkfinderEnabled();

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->target = addrPublished($this->editor, 'Feeding roses in spring');
    $this->post = docSave(lifecycleDraft($this->editor, 'Pruning roses'), $this->editor, docWith(docText('Prune in winter, then think about feeding.')));
    $this->edit = "/admin/content/{$this->post->id}/edit";

    $suggestions = [
        new Suggestion('link-1', 'Link “feeding”', 'A published article on the same subject.', SuggestedChange::link('feeding', $this->target->id)),
        new Suggestion('title', 'A clearer title', '', SuggestedChange::title('Pruning roses in winter')),
        new Suggestion('excerpt', 'An excerpt', '', SuggestedChange::field('excerpt', 'When and how to prune.')),
        new Suggestion('body', 'A tidier opening', '', SuggestedChange::body(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Prune roses in late winter.']]]]])),
        new Suggestion('extra', 'Link “winter”', '', SuggestedChange::title('Winter pruning')),
    ];
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '2 links found', tone: 'ok', suggestions: array_values(array_filter(
        $suggestions,
        fn (Suggestion $suggestion): bool => ! in_array($suggestion->id, array_column(Linkfinder::$settles, 0), true),
    )));

    // How far the page scrolls sideways: none. The kept scrollbar gutter makes the raw difference negative.
    $this->sideways = fn (mixed $page): int => (int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)');

    // Waits until an element's visible text has, or has lost, a sentence; assertSee() looks once.
    $this->shown = fn (mixed $page, string $text, bool $shown = true, string $within = 'body'): mixed => cmWaitUntil($page, ($shown ? '' : '!').'(document.querySelector('.json_encode($within, JSON_THROW_ON_ERROR).')?.innerText ?? \'\').includes('.json_encode($text, JSON_THROW_ON_ERROR).')');

    $this->panel = '[data-test="plugin-panel"]';

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('lists the panel in Tools, pins it to a wide bar, and draws it, the plugin’s name once in its header, with no accessibility issue', function (string $scheme, int $width): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    // A narrow screen has no sidebar to settle, so it waits for the writing area alone.
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), $this->edit);
    $width > 640 ? cmEditorSettled($page) : cmWaitUntil($page, "document.querySelector('.teme-prose') !== null");

    // Tools lists the panel under Plugins, with the plugin's name beside it.
    $page->click('header [data-test="editor-tools"]');
    cmWaitUntil($page, "document.activeElement?.getAttribute('type') === 'search' && document.activeElement.closest('[role=\"dialog\"]') !== null");
    $page->assertSeeIn('[role="dialog"]', 'Plugins')
        ->assertSeeIn('[role="dialog"] [data-slot="tool-row"]:has-text("Link suggestions")', 'Link Finder');

    if ($width > 640) {
        // Pinned, it joins the bar, and opens from there.
        $page->click('button[aria-label="Pin Link suggestions to the bar"]');
        cmWaitUntil($page, "document.querySelector('button[aria-label=\"Unpin Link suggestions\"]')?.getAttribute('aria-pressed') === 'true' && document.querySelector('[data-slot=\"tool-row\"]')?.closest('[aria-busy]')?.getAttribute('aria-busy') === 'false'");
        $page->keys('[role="dialog"] input[type="search"]', 'Escape');
        cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null");

        expect($this->editor->refresh()->preferences['editor.pinned_tools'] ?? [])->toContain('plugin.linkfinder.links');

        $page->click('header button[aria-label="Link suggestions"]');
    } else {
        // A narrow bar keeps only Tools, so the panel is found by typing there.
        $page->page()->locator(':focus')->type('link');
        cmWaitUntil($page, "Array.from(document.querySelectorAll('[data-slot=\"tool-row\"] [data-slot=\"tool-name\"]'), (button) => button.textContent.trim()).join() === 'Link suggestions'");
        $page->page()->locator(':focus')->press('Enter');
    }
    ($this->shown)($page, '2 links found', within: $this->panel);

    // The header names the panel and carries the plugin's mark; inside, sections say what they do.
    $page->assertSeeIn('[data-slot="pane-head"] h2', 'Link suggestions')
        ->assertScript("document.querySelector('[data-slot=\"pane-head\"]').textContent.includes('From Link Finder')")
        ->assertScript("Array.from(document.querySelectorAll('{$this->panel} h3'), (heading) => heading.textContent).join('|') === 'Ask|Suggestions'");

    // A plugin that gives no saved values keeps the pane as it was: the body does not name the plugin.
    expect($page->script("() => document.querySelector('{$this->panel}').innerText.includes('Link Finder')"))->toBeFalse()
        ->and(cmAxeViolations($page))->toBe([])
        ->and(($this->sideways)($page))->toBe(0);
})->with(['light', 'dark'])->with([1440, 375]);

it('runs an action and shows its job’s progress as it moves', function (): void {
    // Which plugin tools may be pinned depends on who is signed in.
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, '2 links found', within: $this->panel);

    $page->click('[data-test="panel-action-find"] button:text-is("Find links")');
    ($this->shown)($page, 'Waiting for a free worker', within: $this->panel);

    // The job starts and gets two of five done; the panel asks again on its own.
    DB::table('tracked_jobs')->update(['state' => JobState::Running->value, 'done' => 2, 'total' => 5]);
    ($this->shown)($page, '2 of 5', within: $this->panel);
    $page->assertPresent('[data-test="plugin-panel-job"][data-state="running"] [role="progressbar"]');
});

it('keeps the panel’s text off the rail’s edges, with the last word of a finished job’s line whole', function (): void {
    // Which plugin tools may be pinned depends on who is signed in.
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1440, 900), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, '2 links found', within: $this->panel);

    $page->click('[data-test="panel-action-find"] button:text-is("Find links")');
    ($this->shown)($page, 'Waiting for a free worker', within: $this->panel);
    DB::table('tracked_jobs')->update(['state' => JobState::Finished->value, 'done' => 5, 'total' => 5, 'ended_at' => now()]);
    ($this->shown)($page, 'Done', within: '[data-test="plugin-panel-jobs"]');

    // The pane's edges are its head's parent; the text keeps 12px from both, and "Done" is not clipped by its own box.
    $gaps = $page->script("() => {
        const pane = document.querySelector('[data-slot=\"pane-head\"]').parentElement.getBoundingClientRect();
        const heading = document.querySelector('{$this->panel} h3').getBoundingClientRect();
        const done = document.querySelector('[data-test=\"plugin-panel-job\"] span:last-child');
        const box = done.getBoundingClientRect();

        return { left: Math.round(heading.left - pane.left), right: Math.round(pane.right - box.right), clipped: done.scrollWidth > done.clientWidth };
    }");

    expect($gaps['left'])->toBeGreaterThanOrEqual(12)
        ->and($gaps['right'])->toBeGreaterThanOrEqual(12)
        ->and($gaps['clipped'])->toBeFalse();
});

it('keeps long words of a plugin’s inside the panel, its buttons too (issue 2011)', function (): void {
    $long = 'Read every published article about roses, then find the words that could lead to them, and also '.str_repeat('a', 100);
    // Each as long as a plugin may make it: 200 characters, 120 and 500.
    Linkfinder::$view = fn (): PanelView => new PanelView(status: $long, tone: 'ok', suggestions: [
        new Suggestion('title', 'Read every article, '.str_repeat('b', 100), $long, SuggestedChange::title($long)),
        new Suggestion('extra', 'Link “winter”', '', SuggestedChange::title('Winter pruning')),
    ]);
    // Which plugin tools may be pinned depends on who is signed in.
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1440, 900), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, 'Read every published article', within: $this->panel);
    $page->click('[data-test="panel-action-find"] button:text-is("Find links")');
    ($this->shown)($page, 'Waiting for a free worker', within: $this->panel);
    DB::table('tracked_jobs')->update(['label' => mb_substr($long, 0, 200), 'state' => JobState::Running->value, 'done' => 2, 'total' => 5]);
    ($this->shown)($page, '2 of 5', within: $this->panel);

    $outside = cmScriptArray($page, "(() => {
        const panel = document.querySelector('{$this->panel}');
        const pane = panel.getBoundingClientRect();

        return [...panel.querySelectorAll('*')]
            .filter((element) => element.closest('.sr-only') === null && element.getBoundingClientRect().width > 0 && element.getBoundingClientRect().right > pane.right + 1)
            .map((element) => element.tagName + ' ' + element.textContent.slice(0, 40));
    })()");

    expect($outside)->toBe([])->and(($this->sideways)($page))->toBe(0);
});

it('uses a title, a field, a link (and undoes it) and a whole article, and discards one', function (): void {
    // Which plugin tools may be pinned depends on who is signed in.
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, 'Link “feeding” to Feeding roses in spring', within: $this->panel);

    // A link: one change, which Undo takes back.
    $page->click('[data-test="panel-suggestion-link-1"] [data-test="panel-suggestion-use"]');
    cmWaitUntil($page, "document.querySelector('.teme-prose a')?.textContent === 'feeding'");
    ($this->shown)($page, 'Suggestion used as one change.');
    $page->click('Undo');
    cmWaitUntil($page, "document.querySelector('.teme-prose a') === null");

    // The title and a field.
    $page->click('[data-test="panel-suggestion-title"] [data-test="panel-suggestion-use"]');
    cmWaitUntil($page, "document.querySelector('#editor-title')?.value === 'Pruning roses in winter'");
    $page->click('[data-test="panel-suggestion-excerpt"] [data-test="panel-suggestion-use"]');
    $page->assertValue('#editor-excerpt', 'When and how to prune.');

    // Discarded: it goes, and the plugin hears it wasn't used.
    $page->click('[data-test="panel-suggestion-extra"] [data-test="panel-suggestion-discard"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"panel-suggestion-extra\"]') === null");

    // A whole article opens as a proposal first.
    $page->assertSeeIn('[data-test="panel-suggestion-body"] [data-test="panel-suggestion-use"]', 'Review the changes');
    $page->click('[data-test="panel-suggestion-body"] [data-test="panel-suggestion-use"]');
    $page->hover('[data-test="ai-use"]')
        ->assertSeeIn('[data-test="panel-suggestion-body"] ins', 'roses')
        ->click('[data-test="ai-use"]');
    ($this->shown)($page, 'Prune roses in late winter.', within: '.teme-prose');

    cmWaitUntil($page, "document.querySelector('[data-test=\"panel-suggestions\"]') === null");

    expect(Linkfinder::$settles)->toEqualCanonicalizing([
        ['link-1', true], ['title', true], ['excerpt', true], ['extra', false], ['body', true],
    ]);
});

it('shows a suggested number in its box, and the old one again on Undo (issue 1671)', function (): void {
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '1 found', suggestions: array_values(array_filter(
        [new Suggestion('length', 'A shorter snippet', '', SuggestedChange::field('max_snippet', 45))],
        fn (Suggestion $each): bool => ! in_array($each->id, array_column(Linkfinder::$settles, 0), true),
    )));
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmOpenSearch(cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit)));
    $page->click('#editor-advanced');
    $page->type('#editor-max-snippet', '30');
    $page->click('header button[aria-label="Link suggestions"]');
    $page->click('[data-test="panel-suggestion-length"] [data-test="panel-suggestion-use"]');
    cmWaitUntil($page, "document.getElementById('editor-max-snippet').value === '45'");

    $page->click('Undo');
    cmWaitUntil($page, "document.getElementById('editor-max-snippet').value === '30'");
});

it('puts a link on its own words when the person types above them while a tag is made (issue 1675)', function (): void {
    $all = [
        new Suggestion('feed', 'Link “feeding”', '', SuggestedChange::link('feeding', $this->target->id)),
        new Suggestion('tag', 'Tag it Roses', '', SuggestedChange::terms('tag', ['Roses'])),
    ];
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '2 found', suggestions: array_values(array_filter(
        $all,
        fn (Suggestion $each): bool => ! in_array($each->id, array_column(Linkfinder::$settles, 0), true),
    )));
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, '2 suggestions', within: $this->panel);

    // The words move while the tag is on its way.
    $page->script("(() => { const { open, send } = XMLHttpRequest.prototype; XMLHttpRequest.prototype.open = function (method, ...rest) { this.makesTag = method.toUpperCase() === 'POST' && String(rest[0]).endsWith('/tags'); return open.call(this, method, ...rest); }; XMLHttpRequest.prototype.send = function (...body) { if (! this.makesTag) { return send.apply(this, body); } document.querySelector('.teme-prose').editor.commands.insertContentAt(1, 'First of all. '); window.moved = true; setTimeout(() => send.apply(this, body), 300); }; })()");
    $page->click('[data-test="panel-suggestions-all"]');
    $page->click('[data-test="panel-suggestions-use"]');
    cmWaitUntil($page, "document.querySelector('.teme-prose a') !== null");

    $page->assertScript('window.moved', true)
        ->assertScript("document.querySelector('.teme-prose a').textContent", 'feeding');
});

it('says AI is switched off for the plugin, in place of its actions', function (): void {
    app(SettingsRegistry::class)->replace(app(AiSettings::class)->group());
    cmSettings([PluginAiSection::onKey('linkfinder') => false], AiSettings::KEY);
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, 'AI switched off for Link Finder', within: $this->panel);

    $page->assertSeeIn($this->panel, 'An administrator switched it off in Settings › AI. The rest of Link Finder still works.')
        ->assertMissing('[data-test="panel-action-find"]');
});

it('says the plugin’s AI budget is used up, in place of its actions', function (): void {
    app(SettingsRegistry::class)->replace(app(AiSettings::class)->group());
    cmSettings([PluginAiSection::budgetKey('linkfinder') => 5], AiSettings::KEY);
    DB::table('ai_plugin_monthly_spend')->insert(['plugin' => 'linkfinder', 'month' => now()->utc()->startOfMonth()->format('Y-m-d'), 'cost_microunits' => 5_000_000, 'requests' => 3, 'unpriced_requests' => 0]);
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, 'Link Finder’s budget used up', within: $this->panel);

    $page->assertSeeIn($this->panel, 'Its AI budget for this month is spent. It can ask AI again when the month ends.')
        ->assertMissing('[data-test="panel-action-find"]');
});

it('says the panel couldn’t be shown, and shows it again on Try again', function (): void {
    $broken = true;
    $view = Linkfinder::$view;
    Linkfinder::$view = function (mixed $context) use (&$broken, $view): PanelView {
        $broken ? throw new RuntimeException('broken') : null;

        return $view($context);
    };
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, 'This panel couldn’t be shown this time.', within: $this->panel);
    $page->assertMissing('[data-test="panel-action-find"]');

    $broken = false;
    $page->click('[data-test="plugin-panel-failed"] button');
    ($this->shown)($page, '2 links found', within: $this->panel);
});

it('uses several suggestions together as one change, names what failed, and brings them back on Undo (issues 1157 and 1188)', function (string $scheme): void {
    $soil = addrPublished($this->editor, 'Which soil do you have?');
    $water = addrPublished($this->editor, 'Watering in a dry summer');
    docSave($this->post, $this->editor, docWith(docText('Read about feeding roses in spring first.'), docText('Good clay soil needs compost.')));
    $all = [
        new Suggestion('feed', 'Feeding roses in spring', '', SuggestedChange::link('feeding roses', $this->target->id, 1, 'Read about feeding roses in spring first.', adjustable: true), [new SuggestionAnswer('never', 'Never suggest this page')]),
        new Suggestion('soil', 'Which soil do you have?', '', SuggestedChange::link('clay soil', $soil->id, 1, 'Good clay soil needs compost.', adjustable: true), [new SuggestionAnswer('never', 'Never suggest this page')]),
        new Suggestion('water', 'Watering in a dry summer', '', SuggestedChange::link('dry summer', $water->id, 1, 'Water in a dry summer.'), [new SuggestionAnswer('never', 'Never suggest this page')]),
    ];
    Linkfinder::$view = fn (): PanelView => new PanelView(status: '3 links found', suggestions: array_values(array_filter(
        $all,
        fn (Suggestion $each): bool => ! in_array($each->id, [...array_column(Linkfinder::$settles, 0), ...array_column(Linkfinder::$answers, 0)], true),
    )));
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['appearance.mode' => $scheme, 'editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);
    $links = "[...document.querySelectorAll('.teme-prose a')].map((link) => link.textContent).join('|')";

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1440, 900), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    ($this->shown)($page, '3 suggestions', within: $this->panel);

    // One word more in the first link; the article shows where the ticked ones go.
    $page->click('[data-test="panel-suggestion-feed"] button[aria-label="More words in the link"]');
    ($this->shown)($page, '3 words', within: '[data-test="panel-suggestion-feed"]');
    $page->click('[data-test="panel-suggestions-all"]');
    ($this->shown)($page, '3 selected', within: $this->panel);
    $page->assertScript("CSS.highlights.get('teme-suggested-link')?.size", 2);
    expect(cmAxeViolations($page))->toBe([]);

    $page->click('[data-test="panel-suggestions-use"]');
    ($this->shown)($page, '2 links added. 1 couldn’t be placed.', within: $this->panel);
    cmWaitUntil($page, "{$links} === 'feeding roses in|clay soil'");
    ($this->shown)($page, 'isn’t in the article any more', within: '[data-test="panel-suggestion-water"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"panel-suggestion-feed\"]') === null");
    expect(cmAxeViolations($page))->toBe([]);

    $page->click('[data-test="panel-suggestions-result"] button');
    cmWaitUntil($page, "{$links} === ''");
    ($this->shown)($page, 'Which soil do you have?', within: $this->panel);

    // The plugin's own answer takes one away.
    $page->click('[data-test="panel-suggestion-soil"] [data-test="panel-suggestion-answer-never"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"panel-suggestion-soil\"]') === null");

    for ($waited = 0; $waited < 50 && Linkfinder::$answers === []; $waited++) {
        $page->wait(0.1);
    }

    expect(Linkfinder::$answers)->toBe([['soil', 'never']])
        ->and(Linkfinder::$settles)->toEqualCanonicalizing([['feed', true], ['soil', true]]);
    cmNoJavaScriptErrors($page);
})->with(['light', 'dark']);
