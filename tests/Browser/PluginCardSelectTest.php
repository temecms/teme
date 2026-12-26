<?php

/**
 * Tests in a real browser that a plugin card's select field shows its declared default, keeps a
 * chosen option after another field of the card is edited, and keeps it through a save and a reload (#1151).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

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
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');
    app()->instance(Elevation::class, new OperatorElevation);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    PluginFixtures::use('cardbox');
    $manifest = app(PluginRegistry::class)->all()['tests/cardbox']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->region = regionCreate($this->editor, 'open', 'sidebar');
    $this->cardId = (string) Str::ulid();
    regionSave($this->region, $this->editor, [['type' => 'plugin-card', 'attrs' => ['id' => $this->cardId, 'card' => 'cardbox:note', 'values' => []]]]);
    $this->edit = "/admin/content/{$this->region->id}/edit";

    // The card's values as the editor's latest autosave keeps them.
    $this->stored = function (): array {
        $autosave = DB::table('content_autosaves')->where('content_id', $this->region->id)->first();
        $document = json_decode((string) ($autosave?->document ?? '{}'), true);

        return (array) ($document['content'][0]['attrs']['values'] ?? []);
    };

    // The Style select's shown choice, in the card's own form or in the rail's.
    $this->shown = fn (string $where): string => "document.querySelector('{$where} #field-style')?.textContent.trim()";

    // Opens a card's settings from its More menu.
    $this->openSettings = function (mixed $page, string $label): mixed {
        $page->hover('[data-node-view-wrapper]:has(> [data-slot="card-head"] span:text-is("'.$label.'"))');
        $page->click('[data-slot="card-head"]:has(span:text-is("'.$label.'")) button[aria-label="More"]');
        cmWaitUntil($page, "document.querySelector('[role=\"menuitem\"]') !== null");
        $page->click('[role="menuitem"]:has-text("Edit")');

        return cmWaitUntil($page, "document.querySelector('[role=\"menuitem\"]') === null");
    };

    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('shows a card select’s default, keeps a choice after another field is edited, and keeps it through a save and a reload (#1151)', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), $this->edit));
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-style') !== null");

    $page->assertScript(($this->shown)('.ProseMirror'), 'Compact');

    $page->click('.ProseMirror #field-style');
    $page->click('[role="option"]:has-text("Full")');
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-body') !== null");
    $page->type('.ProseMirror #field-body', 'Hello');
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-body')?.value === 'Hello'");
    $page->assertScript(($this->shown)('.ProseMirror'), 'Full');

    $page->click('[aria-label="Region settings"] button:text-is("Save draft")');

    // Save draft keeps the draft; wait for the saved draft to hold the choice and the text.
    for ($waited = 0; $waited < 50 && (($this->stored)()['body'] ?? null) !== 'Hello'; $waited++) {
        $page->wait(0.1);
    }

    expect(($this->stored)())->toMatchArray(['style' => 'full', 'body' => 'Hello']);

    // The card has a value now, so it opens collapsed: open its settings from its More menu.
    $page = cmEditorSettled(cmNavigate($page, $this->edit));
    cmWaitUntil($page, "document.querySelector('.ProseMirror').innerText.includes('Hello')");
    ($this->openSettings)($page, 'Note');
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-style') !== null");
    $page->assertScript(($this->shown)('.ProseMirror'), 'Full');
    cmNoJavaScriptErrors($page);
});

it('keeps a choice made in the rail’s card panel, after another field there is edited, through an autosave and a reload (#1151)', function (): void {
    regionSave($this->region, $this->editor, [['type' => 'plugin-card', 'attrs' => ['id' => $this->cardId, 'card' => 'cardbox:note', 'values' => ['body' => 'Hi']]]]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), $this->edit));
    cmWaitUntil($page, "document.querySelector('.ProseMirror').innerText.includes('Hi')");
    // An arrow key from the line below selects the card as a whole, which opens its panel in the rail.
    $page->click('.ProseMirror > p:last-child')->keys('.ProseMirror', 'ArrowUp');
    cmWaitUntil($page, "document.querySelector('#field-style') !== null");

    // Only the rail's form is open: the card in the article is collapsed.
    $page->assertScript(($this->shown)('body'), 'Compact');
    $page->click('#field-style');
    $page->click('[role="option"]:has-text("Full")');
    $page->type('#field-body', 'Hi there');
    cmWaitUntil($page, "document.querySelector('#field-body')?.value === 'Hi there'");
    $page->assertScript("document.querySelector('#field-style')?.textContent.trim()", 'Full');

    // Back to the region's own panel, where Save draft is.
    $page->click('[data-slot="pane-head"] button[aria-label^="Back to the"]');
    $page->click('[aria-label="Region settings"] button:text-is("Save draft")');

    for ($waited = 0; $waited < 50 && (($this->stored)()['body'] ?? null) !== 'Hi there'; $waited++) {
        $page->wait(0.1);
    }

    expect(($this->stored)())->toMatchArray(['style' => 'full', 'body' => 'Hi there']);
    cmNoJavaScriptErrors($page);
});

it('fills in a choice field of a card in an article (#1139)', function (): void {
    $post = lifecycleDraft($this->editor, 'A post');
    docSave($post, $this->editor, docWith(['type' => 'plugin-card', 'attrs' => ['id' => $this->cardId, 'card' => 'cardbox:slot', 'values' => []]]));

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), "/admin/content/{$post->id}/edit"));
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-size') !== null");
    $page->click('.ProseMirror #field-size');
    cmWaitUntil($page, "[...document.querySelectorAll('[role=\"option\"]')].some((option) => option.textContent.includes('For an article'))");
    $page->click('[role="option"]:has-text("For an article")');
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-size')?.textContent.includes('For an article') || document.querySelector('.ProseMirror #field-size')?.value === 'For an article'");
    cmNoJavaScriptErrors($page);
});

it('shows a card’s fields once in an article: in the article for a few, in the side panel for many (#1150)', function (): void {
    $post = lifecycleDraft($this->editor, 'A post');
    $card = fn (string $key, string $value): array => ['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => "cardbox:{$key}", 'values' => [$key === 'slot' ? 'label' : 'title' => $value]]];
    docSave($post, $this->editor, docWith($card('slot', 'Slot words'), $card('banner', 'Banner words'), docText('The end.')));

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), "/admin/content/{$post->id}/edit"));
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-label') !== null");
    // The banner has four fields: none is in the article.
    $page->assertScript("document.querySelector('.ProseMirror #field-title') === null", true)
        ->assertScript("document.querySelector('.ProseMirror').innerText.includes('Banner words')", true);

    // Up from the last line selects the banner: its fields are in the panel.
    $page->click('.ProseMirror > p:last-child')->keys('.ProseMirror', 'ArrowUp');
    cmWaitUntil($page, "document.querySelector('#field-title')?.closest('.ProseMirror') === null && document.querySelector('#field-title') !== null");

    // Past the gap between them is the slot: the panel says where it is filled in, and can copy it.
    $page->keys('.ProseMirror', 'ArrowUp')->keys('.ProseMirror', 'ArrowUp');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-card-in-article\"]') !== null");
    $page->assertScript("document.querySelectorAll('#field-label').length", 1);
    expect(cmAxeViolations($page))->toBe([]);
    $page->click('[data-test="plugin-card-in-article"] button:has-text("Duplicate")');
    cmWaitUntil($page, "document.querySelectorAll('.ProseMirror #field-label').length === 2");
    cmNoJavaScriptErrors($page);
});

it('writes nothing when a person only clicks in a card’s settings (issue 1662)', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), $this->edit));
    cmWaitUntil($page, "document.querySelector('.ProseMirror #field-body') !== null");
    $page->script("window.__updates = 0; document.querySelector('.ProseMirror').editor.on('update', () => { window.__updates += 1; })");

    $page->click('.ProseMirror #field-body');
    $page->page()->locator(':focus')->press('Tab');
    $page->wait(0.5);
    $page->assertScript('window.__updates', 0);

    $page->type('.ProseMirror #field-body', 'Hello');
    cmWaitUntil($page, 'window.__updates > 0');
});
