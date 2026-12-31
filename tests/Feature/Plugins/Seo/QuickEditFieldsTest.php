<?php

/**
 * Tests a plugin's own fields in Quick edit (issue 1841): which it may show there, what the
 * list sends of them, and that a save changes those sent and leaves the rest as they are.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\Seo\SeoValidator;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');

    PluginFixtures::use('fieldnotes');
    PluginRecord::factory()->enabled()->create([
        'name' => 'tests/fieldnotes',
        'code' => 'field-notes',
        'version' => '1.0.0',
        'consent' => ['capabilities' => ['content.read', 'content.write'], 'hosts' => [], 'hooks' => []],
    ]);
    app(PluginRecords::class)->changed();

    $this->post = lifecycleDraft($this->editor, 'Harbour news');
    $this->hold = fn (array $values) => ContentRevision::query()->whereKey($this->post->working_revision_id)->update(['fields' => json_encode(['plugin_field_notes' => $values], JSON_THROW_ON_ERROR)]);
    $this->stored = fn (): array => (array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($this->post->id)->working_revision_id)->fields;
    $this->save = fn (array $data) => $this->actingAs($this->editor)->from('/admin/posts')->patch(route('content.details', ['type' => 'posts', 'content' => $this->post->id]), [
        'expected_revision_id' => Content::query()->findOrFail($this->post->id)->working_revision_id,
        'title' => 'Harbour news',
        ...$data,
    ]);
});

afterEach(fn () => PluginFixtures::forget());

it('refuses a field Quick edit can’t show, and more than three of them', function (array $fields, string $error): void {
    $section = [...PluginFixtures::manifest('fieldnotes')['contributes']['searchSection'], 'fields' => $fields];

    expect(app(SeoValidator::class)->errors(['searchSection' => $section], []))->toBe([$error]);
})->with([
    'four' => [array_map(fn (int $n): array => ['key' => "f{$n}", 'type' => 'text', 'label' => "F {$n}", 'quickEdit' => true], range(1, 4)), 'A plugin can show at most 3 fields in Quick edit.'],
    'a list' => [[['key' => 'phrases', 'type' => 'list', 'label' => 'Phrases', 'quickEdit' => true]], 'A field’s quickEdit must be true or false, and Quick edit shows no multiselect, no list, and no select whose choices come from the plugin.'],
    'choices the plugin lists' => [[['key' => 'section', 'type' => 'select', 'choices' => 'plugin', 'label' => 'Section', 'quickEdit' => true]], 'A field’s quickEdit must be true or false, and Quick edit shows no multiselect, no list, and no select whose choices come from the plugin.'],
    'a word' => [[['key' => 'focus', 'type' => 'text', 'label' => 'Focus', 'quickEdit' => 'yes']], 'A field’s quickEdit must be true or false, and Quick edit shows no multiselect, no list, and no select whose choices come from the plugin.'],
]);

it('sends the list the fields to show and their values alone, and none of an item the person may not edit', function (): void {
    ($this->hold)(['keyphrase' => 'tides', 'note' => 'Kept to the editor']);
    $props = $this->actingAs($this->editor)->get('/admin/posts')->assertOk()->viewData('page')['props'];

    expect(array_column($props['quickEditFields'], 'plugin'))->toBe(['Field Notes'])
        ->and(array_column($props['quickEditFields'][0]['fields'], 'key'))->toBe(['keyphrase', 'reviewed', 'contact'])
        ->and($props['rows'][0]['pluginValues'])->toBe(['plugin_field_notes' => ['keyphrase' => 'tides']]);

    $row = $this->actingAs(User::factory()->create()->assignRole('author'))->get('/admin/posts')->assertOk()->viewData('page')['props']['rows'][0];

    expect($row['canEdit'])->toBeFalse()->and($row)->not->toHaveKey('pluginValues');
});

it('changes the values sent and leaves the plugin’s others, and the item’s other fields, as they are', function (): void {
    ($this->hold)(['keyphrase' => 'tides', 'note' => 'Stays', 'phrases' => ['moorings']]);

    ($this->save)(['plugin_values' => ['plugin_field_notes' => ['keyphrase' => ' spring tides ', 'reviewed' => true]]])->assertSessionHasNoErrors();
    expect(($this->stored)()['plugin_field_notes'])->toEqual(['keyphrase' => 'spring tides', 'reviewed' => true, 'note' => 'Stays', 'phrases' => ['moorings']]);

    // A save that sends none of them changes none.
    ($this->save)(['title' => 'Harbour news today'])->assertSessionHasNoErrors();
    expect(($this->stored)()['plugin_field_notes'])->toEqual(['keyphrase' => 'spring tides', 'reviewed' => true, 'note' => 'Stays', 'phrases' => ['moorings']]);
});

it('takes a value out, down to the plugin’s last one', function (): void {
    ($this->hold)(['keyphrase' => 'tides']);

    ($this->save)(['plugin_values' => ['plugin_field_notes' => ['keyphrase' => null]]])->assertSessionHasNoErrors();

    expect(($this->stored)())->not->toHaveKey('plugin_field_notes');
});

it('puts a published item’s new value live with the save', function (): void {
    listsPublish($this->post, $this->editor);

    ($this->save)(['plugin_values' => ['plugin_field_notes' => ['keyphrase' => 'tides']]])->assertSessionHasNoErrors();

    expect(Content::query()->findOrFail($this->post->id)->fields['plugin_field_notes'])->toBe(['keyphrase' => 'tides']);
});

it('refuses a value that doesn’t fit under its own field, and a key no plugin shows here, writing nothing', function (array $values, array $errors): void {
    $revisions = ContentRevision::query()->count();
    $answer = ($this->save)(['title' => 'Changed', 'plugin_values' => $values]);

    $errors === [] ? $answer->assertSessionHasNoErrors() : $answer->assertSessionHasErrors($errors);
    expect(ContentRevision::query()->count())->toBe($errors === [] ? $revisions + 1 : $revisions)
        ->and(($this->stored)())->toBe([]);
})->with([
    'not an email address' => [['plugin_field_notes' => ['contact' => 'nobody']], ['fields.plugin_field_notes.contact' => '“Contact” doesn’t take that value.']],
    'a field it doesn’t have' => [['plugin_field_notes' => ['colour' => 'red']], ['fields.plugin_field_notes.colour' => '“Field notes” has no field colour.']],
    'another plugin’s key, passed over' => [['plugin_other' => ['keyphrase' => 'tides'], 'featured_image' => ['id' => 'x']], []],
]);
