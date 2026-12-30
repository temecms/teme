<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\RestoreRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\RestoreRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Export\Kinds\ContentsKind;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\RemovePluginDataInput;
use App\Domain\Plugins\Operations\RemovePluginData;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\Queries\PluginsScreen;
use App\Domain\Plugins\Seo\PluginItemValues;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Plugins\Seo\SeoDeclarations;
use App\Domain\Plugins\Seo\SeoValidator;
use App\Domain\Support\Security\DeniedElevation;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Export\ExportAs;
use Tests\Fixtures\Import\ContentImports;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/**
 * Enables Field Notes, agreeing to all it asks, as the operator.
 */
function fieldNotesEnabled(): void
{
    PluginFixtures::use('fieldnotes');
    $manifest = app(PluginRegistry::class)->find('tests/fieldnotes')?->manifest;
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/fieldnotes', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], [], [], null));
    app()->forgetInstance(Elevation::class);
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->save = function (Content $item, array $fields): Content {
        $item->refresh();
        $revision = ContentRevision::query()->findOrFail($item->working_revision_id);

        app(SaveDraft::class)->execute(new SaveDraftInput(
            $item->id,
            (string) $revision->title,
            (array) $revision->document,
            [...(array) $revision->fields, ...$fields],
            $item->working_revision_id,
            (string) $this->editor->id,
        ));

        return $item->refresh();
    };
    $this->stored = fn (Content $item): array => (array) ContentRevision::query()->findOrFail($item->refresh()->working_revision_id)->fields;
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('accepts every content type, a side placement, the new kinds of field and more than eight fields', function (): void {
    $section = PluginFixtures::manifest('fieldnotes')['contributes']['searchSection'];
    $section['fields'] = [...$section['fields'], ...array_map(fn (int $n): array => ['key' => "extra_{$n}", 'type' => 'text', 'label' => "Extra {$n}"], range(1, SeoValidator::MOST_FIELDS - count($section['fields'])))];

    expect(app(SeoValidator::class)->errors(['searchSection' => $section], []))->toBe([]);
});

it('refuses each new declaration out of bounds, in one plain sentence each', function (array $changes, string $error): void {
    $section = [...PluginFixtures::manifest('fieldnotes')['contributes']['searchSection'], ...$changes];

    expect(app(SeoValidator::class)->errors(['searchSection' => $section], []))->toContain($error);
})->with([
    'too many fields' => [['fields' => array_map(fn (int $n): array => ['key' => "f{$n}", 'type' => 'text', 'label' => "F {$n}"], range(1, 25))], 'A side panel section can hold at most 24 fields.'],
    'every type and one more' => [['types' => ['*', 'post']], 'A side panel section names every content type with "*" alone.'],
    'another placement' => [['placement' => 'footer'], 'A Search and social section’s placement must be tab, side or search.'],
    'three on the Search tab' => [['placement' => 'search', 'fields' => array_map(fn (int $n): array => ['key' => "f{$n}", 'type' => 'text', 'label' => "F {$n}"], range(1, 3))], 'A plugin can put at most 2 fields on the Search tab. With more, give them a tab of their own.'],
    'search on a number' => [['fields' => [['key' => 'score', 'type' => 'number', 'label' => 'Score', 'search' => true]]], 'Only a text, textarea or list field takes search, and it must be true or false.'],
    'a multiselect without options' => [['fields' => [['key' => 'tags', 'type' => 'multiselect', 'label' => 'Tags']]], 'A select or multiselect field needs its options, each a value and a label.'],
    'an unknown kind' => [['fields' => [['key' => 'colour', 'type' => 'colour', 'label' => 'Colour']]], 'A side panel field’s type must be text, textarea, number, boolean, select, url, date, email, multiselect or list.'],
]);

it('shows fields that name every type on posts, pages and any other type, but never on a theme’s region', function (): void {
    fieldNotesEnabled();
    $fields = app(PluginSearchFields::class);

    expect(array_keys($fields->for('post')))->toBe(['plugin_field_notes'])
        ->and(array_keys($fields->for('page')))->toBe(['plugin_field_notes'])
        ->and(array_keys($fields->for('recipe')))->toBe(['plugin_field_notes'])
        ->and($fields->for('region'))->toBe([])
        ->and($fields->tabsFor('page')[0]['placement'])->toBe('side')
        ->and(array_column($fields->tabsFor('page')[0]['fields'], 'type'))->toBe(['text', 'boolean', 'list', 'textarea', 'date', 'email', 'multiselect'])
        ->and(SeoDeclarations::consentWords(app(PluginRegistry::class)->find('tests/fieldnotes')->manifest))->toBe(['Add a section, “Field notes”, to the editor’s side panel for every content type, whose values are saved with each item.', 'The words in its fields “Focus keyphrase” and “Related phrases” are found by the site’s public search once an item is published.']);
});

it('saves each new kind of field as declared, on a page as on a post', function (): void {
    fieldNotesEnabled();
    $page = lifecycleDraft($this->editor, 'About the harbour', 'page');

    $page = ($this->save)($page, ['plugin_field_notes' => [
        'phrases' => [' tides ', '', 'moorings'],
        'due' => '2027-02-28',
        'contact' => 'harbour@example.org',
        'audiences' => ['sailors', 'locals'],
    ]]);

    expect(($this->stored)($page)['plugin_field_notes'])->toEqual(['phrases' => ['tides', 'moorings'], 'due' => '2027-02-28', 'contact' => 'harbour@example.org', 'audiences' => ['sailors', 'locals']]);
});

it('refuses a value a new kind of field doesn’t take, writing nothing', function (string $key, mixed $value): void {
    fieldNotesEnabled();
    $post = lifecycleDraft($this->editor, 'Harbour news');
    $revisions = ContentRevision::query()->count();

    expect(fn () => ($this->save)($post, ['plugin_field_notes' => [$key => $value]]))->toThrow(ValidationException::class)
        ->and(ContentRevision::query()->count())->toBe($revisions)
        ->and(($this->stored)($post))->not->toHaveKey('plugin_field_notes');
})->with([
    'not a date' => ['due', '2027-02-30'],
    'not an address' => ['contact', 'harbour at example'],
    'an option it lacks' => ['audiences', ['sailors', 'pirates']],
    'an option twice' => ['audiences', ['sailors', 'sailors']],
    'a list of too many' => ['phrases', array_fill(0, SeoValidator::MOST_LIST_ENTRIES + 1, 'tides')],
    'an entry too long' => ['phrases', [str_repeat('a', 41)]],
]);

it('adds the words of fields marked for search to a published item’s search text, and no others', function (): void {
    fieldNotesEnabled();
    $post = lifecycleDraft($this->editor, 'Harbour news');
    $post = ($this->save)($post, ['plugin_field_notes' => ['keyphrase' => 'lighthouse keeper', 'phrases' => ['breakwater'], 'note' => 'quayside secret']]);
    $found = fn (string $words): bool => DB::table('contents')->where('id', $post->id)->whereRaw('search_tsv @@ plainto_tsquery(search_config::regconfig, ?)', [$words])->exists();

    expect($found('lighthouse'))->toBeFalse();

    listsPublish($post, $this->editor);

    expect($found('lighthouse keeper'))->toBeTrue()
        ->and($found('breakwater'))->toBeTrue()
        ->and($found('quayside'))->toBeFalse();
});

it('keeps the values with each revision, and a restore brings them back', function (): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    $first = $post->working_revision_id;
    $post = ($this->save)($post, ['plugin_field_notes' => ['keyphrase' => 'tides']]);

    expect(($this->stored)($post)['plugin_field_notes'])->toBe(['keyphrase' => 'tides']);

    app(RestoreRevision::class)->execute(new RestoreRevisionInput($post->id, $first, (string) $this->editor->id));

    expect(($this->stored)($post)['plugin_field_notes'])->toBe(['keyphrase' => 'ferries']);
});

it('writes the values to the export as stored, and an import keeps them while the plugin is off', function (): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries', 'audiences' => ['sailors']]]);
    listsPublish($post, $this->editor);

    $line = collect(ExportAs::kindLines(app(ContentsKind::class)))->firstWhere('id', $post->id);

    expect(json_decode((string) json_encode($line['published']['fields']), true)['plugin_field_notes'])->toEqual(['keyphrase' => 'ferries', 'audiences' => ['sailors']]);

    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));

    $imported = ContentImports::import(ContentImports::item($this->editor, ['slug' => 'harbour-news-imported', 'wordpressPath' => 'harbour-news-imported', 'fields' => ['plugin_field_notes' => ['keyphrase' => 'ferries', 'audiences' => ['sailors']], 'plugin_odd' => [['not', 'an', 'object']]]]));

    expect(($this->stored)(Content::query()->findOrFail($imported['contentId'])))->toHaveKey('plugin_field_notes', ['keyphrase' => 'ferries', 'audiences' => ['sailors']])
        ->not->toHaveKey('plugin_odd');
});

it('keeps the values while the plugin is disabled, and through its removal unless asked to delete them', function (): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));

    // A save while it is off keeps them as they are.
    $post = ($this->save)($post, ['plugin_field_notes' => ['keyphrase' => 'overwritten']]);

    expect(($this->stored)($post)['plugin_field_notes'])->toBe(['keyphrase' => 'ferries'])
        ->and(PluginItemValues::itemCount('field-notes'))->toBe(1)
        ->and(fn () => app(RemovePluginData::class)->execute(new RemovePluginDataInput('tests/fieldnotes', null)))->toThrow(ValidationException::class, 'It has no tables to remove.')
        ->and(($this->stored)($post)['plugin_field_notes'])->toBe(['keyphrase' => 'ferries']);
});

it('deletes the values from every version of every item when asked, and logs how many items', function (): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    listsPublish($post, $this->editor);
    $post = ($this->save)($post, ['plugin_field_notes' => ['keyphrase' => 'tides']]);
    DB::table('content_revisions')->where('id', $post->working_revision_id)->update(['fields' => DB::raw("fields || '{\"plugin_seokit\": {\"focus\": \"kept\"}}'::jsonb")]);
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));

    app(RemovePluginData::class)->execute(new RemovePluginDataInput('tests/fieldnotes', null, deleteValues: true));

    $holding = fn (string $table): int => DB::table($table)->whereRaw('jsonb_exists(fields, ?)', ['plugin_field_notes'])->count();
    $context = json_decode((string) DB::table('security_events')->where('type', 'plugin.data_removed')->sole()->context, true);

    expect($holding('content_revisions'))->toBe(0)
        ->and($holding('contents'))->toBe(0)
        ->and($holding('content_autosaves'))->toBe(0)
        ->and(($this->stored)($post)['plugin_seokit'])->toBe(['focus' => 'kept'])
        ->and($context['items_cleared'])->toBe(1)
        ->and(PluginItemValues::itemCount('field-notes'))->toBe(0);
});

it('deletes nothing for someone who may not manage plugins, or whose password check is refused', function (?string $role): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));
    $actor = $role === null ? null : (string) User::factory()->create()->assignRole($role)->id;
    app()->instance(Elevation::class, $role === null ? new DeniedElevation : new OperatorElevation);

    expect(fn () => app(RemovePluginData::class)->execute(new RemovePluginDataInput('tests/fieldnotes', $actor, deleteValues: true)))->toThrow(AuthorizationException::class)
        ->and(($this->stored)($post)['plugin_field_notes'])->toBe(['keyphrase' => 'ferries'])
        ->and(DB::table('security_events')->where('type', 'plugin.data_removed')->exists())->toBeFalse();
})->with(['an editor' => 'editor', 'a refused password' => null]);

it('offers the deletion on the Plugins screen once a plugin with fields is off, counting the items only when asked', function (): void {
    fieldNotesEnabled();
    ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    $row = fn (): array => collect(app(PluginsScreen::class)->rows())->firstWhere('name', 'tests/fieldnotes');
    $admin = User::factory()->create()->assignRole('administrator');

    expect($row()['savedData']['mayHoldValues'])->toBeFalse()
        ->and($row()['canRemoveData'])->toBeFalse();

    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));
    app()->forgetInstance(Elevation::class);
    $scans = 0;
    DB::listen(function ($query) use (&$scans): void {
        $scans += str_contains($query->sql, 'jsonb_exists') ? 1 : 0;
    });

    expect($row()['savedData']['mayHoldValues'])->toBeTrue()
        ->and($row()['savedData'])->not->toHaveKey('items')
        ->and($row()['canRemoveData'])->toBeTrue()
        ->and($scans)->toBe(0);

    $this->actingAs($admin)->getJson(route('plugins.saved-values', 'field-notes'))->assertOk()->assertExactJson(['items' => 1]);
    $this->actingAs($this->editor)->getJson(route('plugins.saved-values', 'field-notes'))->assertForbidden();
});

it('counts the items whose values the removal deletes, wherever they are kept', function (): void {
    fieldNotesEnabled();
    $kept = ($this->save)(lifecycleDraft($this->editor, 'In a revision'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    $unsaved = lifecycleDraft($this->editor, 'Only unsaved work');
    DB::table('content_autosaves')->insert(['id' => strtolower((string) Str::ulid()), 'content_id' => $unsaved->id, 'user_id' => $this->editor->id, 'based_on_revision_id' => $unsaved->working_revision_id, 'title' => 'Only unsaved work', 'document' => '{"type":"doc","content":[]}', 'fields' => '{"plugin_field_notes":{"keyphrase":"tides"}}', 'terms' => '[]', 'saved_at' => now()]);

    expect(PluginItemValues::itemCount('field-notes'))->toBe(2)
        ->and(PluginItemValues::itemIds('field-notes'))->toEqualCanonicalizing([$kept->id, $unsaved->id]);
});

it('removes the values through the Plugins screen’s remove-data request when delete_values is ticked', function (bool $ticked): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/fieldnotes', null));
    app()->forgetInstance(Elevation::class);
    $admin = User::factory()->create()->assignRole('administrator');

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
        ->post(route('plugins.remove-data', 'field-notes'), $ticked ? ['delete_values' => '1'] : [])
        ->assertRedirect(route('plugins.index'));

    expect(PluginItemValues::itemCount('field-notes'))->toBe($ticked ? 0 : 1)
        ->and(array_key_exists('plugin_field_notes', ($this->stored)($post)))->toBe(! $ticked);
})->with(['ticked' => true, 'not ticked' => false]);

it('keeps an imported item saveable: a key the plugin doesn’t declare, or a value it doesn’t take, sent back unchanged is dropped', function (): void {
    $imported = ContentImports::import(ContentImports::item($this->editor, ['status' => 'draft', 'fields' => ['plugin_field_notes' => ['keyphrase' => 'ferries', 'retired' => 'old', 'due' => 'someday']]]));
    fieldNotesEnabled();
    $item = Content::query()->findOrFail($imported['contentId']);

    $item = ($this->save)($item, []);

    expect(($this->stored)($item)['plugin_field_notes'])->toBe(['keyphrase' => 'ferries'])
        ->and(fn () => ($this->save)($item, ['plugin_field_notes' => ['keyphrase' => 'ferries', 'retired' => 'new']]))->toThrow(ValidationException::class, 'has no field retired');
});

it('caps each imported text at 2,000 characters, leaving out a plugin’s values that go past it', function (array $values): void {
    $imported = ContentImports::import(ContentImports::item($this->editor, ['status' => 'draft', 'fields' => ['plugin_field_notes' => $values]]));

    expect(($this->stored)(Content::query()->findOrFail($imported['contentId'])))->not->toHaveKey('plugin_field_notes');
})->with([
    'a long value' => [['note' => str_repeat('a', 2_001)]],
    'a long entry' => [['phrases' => ['tides', str_repeat('a', 2_001)]]],
]);

it('tells the person, when they agree, that the words of fields marked for search reach the site’s public search', function (): void {
    PluginFixtures::use('fieldnotes');

    expect(SeoDeclarations::consentWords(app(PluginRegistry::class)->find('tests/fieldnotes')->manifest))
        ->toContain('The words in its fields “Focus keyphrase” and “Related phrases” are found by the site’s public search once an item is published.');
});

it('puts one or two fields on the Search tab, and says so when the plugin is turned on (issue 1933)', function (): void {
    PluginFixtures::use('phraser');
    $manifest = app(PluginRegistry::class)->find('tests/phraser')->manifest;
    $section = $manifest->contributes()['searchSection'];
    $two = [...$section, 'fields' => [...$section['fields'], ['key' => 'other', 'type' => 'text', 'label' => 'Other phrase']]];

    expect(app(SeoValidator::class)->errors(['searchSection' => $two], []))->toBe([])
        ->and(SeoDeclarations::section($manifest)['placement'] ?? null)->toBe('search')
        ->and(SeoDeclarations::consentWords($manifest))->toContain('Add “Target phrase” to the Search tab of Search and social for Posts, saved with each item.')
        ->and(PluginWords::fieldsOnSearch(['Target phrase', 'Other phrase'], ['Posts', 'Pages']))->toBe('Add “Target phrase” and “Other phrase” to the Search tab of Search and social for Posts, Pages, saved with each item.');
});

it('names a side panel section by where it is in its refusals', function (): void {
    $section = [...PluginFixtures::manifest('fieldnotes')['contributes']['searchSection'], 'label' => str_repeat('a', 25)];

    expect(app(SeoValidator::class)->errors(['searchSection' => $section], []))->toContain('A side panel section’s label must be 1 to 24 characters.')
        ->and(app(SeoValidator::class)->errors(['searchSection' => [...$section, 'placement' => 'tab']], []))->toContain('A Search and social section’s label must be 1 to 24 characters.');
});

it('never gives a plugin’s values on the public read API', function (): void {
    fieldNotesEnabled();
    $post = ($this->save)(lifecycleDraft($this->editor, 'Harbour news'), ['plugin_field_notes' => ['keyphrase' => 'ferries']]);
    listsPublish($post, $this->editor);

    $answer = $this->getJson('/api/v1/items/'.$post->id);

    expect((string) $answer->getContent())->not->toContain('plugin_field_notes')
        ->not->toContain('ferries');
});

it('keeps a list’s filled lines when the editor sends blank ones, as a line just started', function (): void {
    fieldNotesEnabled();

    // The request trims each line and makes an empty one null.
    expect(app(PluginSearchFields::class)->validate('post', ['plugin_field_notes' => ['phrases' => ['ferries', null, '  tides  ', '']]], []))
        ->toBe(['plugin_field_notes' => ['phrases' => ['ferries', 'tides']]]);
});
