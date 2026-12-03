<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\Models\PluginRecord;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * A plugin's own fields placed in the side panel (issue 856,
 * docs/guides/developers/plugins/seo.md): drawn as a closed section of the
 * editor's rail, never as a tab in Search and social, and saved with the item.
 */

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

    PluginFixtures::use('fieldnotes');
    PluginRecord::factory()->enabled()->create([
        'name' => 'tests/fieldnotes',
        'code' => 'field-notes',
        'version' => '1.0.0',
        'consent' => ['capabilities' => ['content.read', 'content.write'], 'hosts' => [], 'hooks' => []],
    ]);

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Harbour news');
    $this->edit = "/admin/content/{$this->post->id}/edit";
    $this->stored = fn (): array => (array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($this->post->id)->working_revision_id)->fields;

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('draws the plugin’s fields as a closed side panel section, not a Search and social tab, and saves a list and a multiselect', function (): void {
    $section = '[aria-label="Post settings"] [data-test="side-section-field-notes"]';
    $trigger = '#editor-side-plugin_field_notes';

    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));

    $page->assertScript('document.querySelector('.json_encode($section).') !== null')
        ->assertScript("document.querySelector('{$trigger}')?.getAttribute('aria-expanded') === 'false'")
        ->assertScript("document.getElementById('editor-plugin_field_notes-phrases') === null");

    cmOpenSearch($page)
        ->assertScript("[...document.querySelectorAll('[data-test=\"search-section\"] [role=\"tab\"]')].every((tab) => tab.textContent.trim() !== 'Field notes')");

    $page->click($trigger);
    cmWaitUntil($page, "document.querySelector('{$trigger}')?.getAttribute('aria-expanded') === 'true' && document.getElementById('editor-plugin_field_notes-phrases') !== null");

    $page->type('#editor-plugin_field_notes-phrases', "ferries\n  tides  \n")
        ->click('#editor-plugin_field_notes-audiences-sailors')
        ->click('#editor-plugin_field_notes-audiences-locals');

    // Saves with Save draft once the editor's own save of the change has landed (SearchSectionTest).
    $state = "document.querySelector('[data-test=\"save-state\"]')";
    cmWaitUntil($page, "{$state}?.dataset.state === 'saved' && {$state}?.dataset.savedAt !== undefined");
    $before = Content::query()->findOrFail($this->post->id)->working_revision_id;
    $page->click('[aria-label="Post settings"] button:text-is("Save draft")');

    for ($tries = 0; $tries < 100 && Content::query()->findOrFail($this->post->id)->working_revision_id === $before; $tries++) {
        usleep(100_000);
    }

    expect(Content::query()->findOrFail($this->post->id)->working_revision_id)->not->toBe($before)
        ->and(($this->stored)()['plugin_field_notes'] ?? null)->toEqual(['phrases' => ['ferries', 'tides'], 'audiences' => ['sailors', 'locals']]);
});
