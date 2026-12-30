<?php

/**
 * Tests a plugin's own fields in the Quick edit panel, on a computer and a phone (issue 1841).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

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
    ContentRevision::query()->whereKey($this->post->working_revision_id)->update(['fields' => json_encode(['plugin_field_notes' => ['keyphrase' => 'tides', 'note' => 'Stays']], JSON_THROW_ON_ERROR)]);
    $this->stored = fn (): array => (array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($this->post->id)->working_revision_id)->fields;

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get('/admin/posts')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('shows a plugin’s fields below Teme’s under its name, says what is wrong under a field, and saves them with the rest', function (int $width, string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $field = fn (string $key): string => "#quick-{$this->post->id}-plugin_field_notes-{$key}";
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), '/admin/posts');
    $page->click('button:text-is("Quick edit")');
    shellSettled($page, '[data-test="quick-edit-field-notes"]');

    $page->assertScript('[...document.querySelectorAll(\'[data-test="quick-edit-fields"] section h3\')].at(-1).textContent', 'Field Notes')
        ->assertValue($field('keyphrase'), 'tides')
        // What it keeps to the editor isn't here.
        ->assertDontSee('Private note');
    $page->script('document.querySelector(\'[data-test="quick-edit-field-notes"]\').scrollIntoView({ block: "end" })');
    cmNoAccessibilityIssues($page, 3);
    $page->fill($field('keyphrase'), 'spring tides')
        ->click($field('reviewed'))
        ->fill($field('contact'), 'nobody')
        ->click('[data-test="quick-edit-actions"] button:text-is("Save")');
    cmWaitUntil($page, "document.querySelector('{$field('contact')}-error')?.textContent === '“Contact” doesn’t take that value.'");

    $page->fill($field('contact'), '')->click('[data-test="quick-edit-actions"] button:text-is("Save")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="quick-edit-fields"]\') === null');
    expect(($this->stored)()['plugin_field_notes'])->toEqual(['keyphrase' => 'spring tides', 'reviewed' => true, 'note' => 'Stays']);

    // Opened again, it shows what was saved.
    $page->click('button:text-is("Quick edit")');
    shellSettled($page, '[data-test="quick-edit-field-notes"]');
    $page->assertValue($field('keyphrase'), 'spring tides')->assertAttribute($field('reviewed'), 'aria-checked', 'true');
})->with([[1280, 'light'], [375, 'dark']]);
