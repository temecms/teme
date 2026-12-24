<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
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
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Plugins\Drafter\Drafter;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/drafter/src/Drafter.php';

uses(RefreshDatabase::class);

/*
 * The parts a plugin draws itself in the editor (issue 1362): a pane beside
 * the article that changes it as one undoable change and opens a full
 * screen, the control of its own field, and a tab in the picture picker; a
 * part that breaks leaves one line, and the editor goes on.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // Enabled the way an administrator enables it, so the loader starts it in the browser's server.
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('drafter');
    $manifest = app(PluginRegistry::class)->find('tests/drafter')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/drafter', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->ferry = mediaUpload($this->editor, mediaJpeg(900, 600), 'ferry.jpg')->refresh();
    Drafter::$picture = $this->ferry->id;
    Drafter::$asked = [];

    $paragraph = fn (string $text): array => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    $this->post = app(CreateDraft::class)->execute(new CreateDraftInput(
        type: 'post',
        title: 'Harbour news',
        document: ['type' => 'doc', 'content' => [$paragraph('Good morning. The ferry leave at nine. Bring a coat.'), $paragraph('Second paragraph.')]],
        fields: [],
        actorId: (string) $this->editor->id,
    ));
    $this->edit = "/admin/content/{$this->post->id}/edit";
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
    $this->open = fn (mixed $page, string $label): mixed => $page->click('header [data-test="editor-tools"]')->click('[data-slot="tool-row"] >> text="'.$label.'"');
});

afterEach(fn () => PluginFixtures::forget());

const ES_BODY = 'document.querySelector(".ProseMirror")?.textContent ?? ""';

it('draws a plugin’s pane, puts its change in the article as one that can be undone, and opens its full screen', function (int $width): void {
    // A narrow screen has no sidebar to settle, so it waits for the writing area alone.
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), $this->edit);
    $width > 640 ? cmEditorSettled($page) : cmWaitUntil($page, 'document.querySelector(".ProseMirror") !== null');
    ($this->open)($page, 'Improve this draft');
    cmWaitUntil($page, 'document.querySelector("[data-test=drafter-pane]") !== null');
    $page->assertSeeIn('[data-test="drafter-title"]', 'About: Harbour news');
    expect(Drafter::$asked)->toContain(['improve', $this->post->id]);
    $page->screenshot(filename: 'spots-pane-'.$width);

    $page->click('[data-test="drafter-apply"]');
    cmWaitUntil($page, '('.ES_BODY.').includes("Good morning. The ferry leaves at nine. Bring a coat.")');
    $page->click('[data-test="drafter-undo"]');
    cmWaitUntil($page, '('.ES_BODY.').includes("The ferry leave at nine.")');

    // The full screen asks before work is lost, then puts its result in the article.
    $page->click('[data-test="drafter-rewrite"]');
    shellSettled($page, '[data-test="plugin-full-screen"]');
    $page->fill('[data-test="drafter-text"]', 'The nine o’clock ferry leaves on time.');
    $page->screenshot(filename: 'spots-full-'.$width);
    $page->keys('[data-test="drafter-text"]', 'Escape');
    cmWaitUntil($page, 'document.querySelector("[data-test=plugin-full-screen-leave]") !== null');
    $page->click('[data-test="plugin-full-screen-leave"] >> text="Keep working"');
    cmWaitUntil($page, 'document.querySelector("[data-test=plugin-full-screen-leave]") === null');
    $page->click('[data-test="plugin-full-screen-action"]');
    cmWaitUntil($page, '('.ES_BODY.').includes("Good morning. The nine o’clock ferry leaves on time. Bring a coat.") && document.querySelector("[data-test=plugin-full-screen]") === null');
    cmNoJavaScriptErrors($page);
})->with(['wide' => 1440, 'phone' => 390]);

it('draws a plugin’s own control for its field, and saves what it chose with the article', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1440, 900)->navigate($this->edit));
    $page->click('#editor-side-plugin_drafter');
    cmWaitUntil($page, 'document.querySelector("[data-test=drafter-field]") !== null');
    $page->screenshot(filename: 'spots-field');
    $page->script('() => { window.esBefore = document.querySelector("[data-test=save-state]")?.dataset.savedAt ?? "none"; }');
    $page->click('[data-test="drafter-Bluesky"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=drafter-Bluesky]")?.getAttribute("aria-pressed") === "true"');

    // The editor saves the change by itself, then Save draft makes it a revision; each moves the time it shows.
    $savedAt = 'document.querySelector("[data-test=save-state]")?.dataset.savedAt';
    cmWaitUntil($page, 'document.querySelector("[data-test=save-state]")?.dataset.state === "saved" && window.esBefore !== undefined && '.$savedAt.' !== window.esBefore');
    $page->script('() => { window.esBefore = '.$savedAt.'; }');
    $page->click('[aria-label="Post settings"] button:text-is("Save draft")');
    cmWaitUntil($page, $savedAt.' !== window.esBefore');

    $fields = (array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($this->post->id)->working_revision_id)->fields;
    expect($fields['plugin_drafter'] ?? null)->toEqual(['networks' => ['Bluesky']]);
    cmNoJavaScriptErrors($page);
});

it('draws a plugin’s tab in the picture picker, and uses the picture it brings in', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1440, 900)->navigate($this->edit));
    $page->click('button:has-text("Add a featured image")');
    cmWaitUntil($page, 'document.querySelector("[data-test=picker-spot-tab]") !== null');
    $page->click('[data-test="picker-spot-tab"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=drafter-photos]") !== null');
    $page->click('[data-test="drafter-bring"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=media-modal-details] input, [data-test=media-modal-details] textarea") !== null');
    $page->screenshot(filename: 'spots-picker');
    $page->click('[role="dialog"] button:text-is("Set featured image")');
    cmWaitUntil($page, 'document.querySelector("[role=dialog]") === null');
    $page->assertSee('ferry');
    cmNoJavaScriptErrors($page);
});

it('leaves one line for a part that breaks, and the editor goes on', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->resize(1440, 900)->navigate($this->edit));
    ($this->open)($page, 'Broken pane');
    cmWaitUntil($page, 'document.querySelector("[data-test=plugin-spot-failed]") !== null');
    $page->assertSeeIn('[data-test="plugin-spot-failed"]', 'Drafter couldn’t show its pane. The rest of the editor is fine.');
    ($this->open)($page, 'Improve this draft');
    cmWaitUntil($page, 'document.querySelector("[data-test=drafter-pane]") !== null');
});
