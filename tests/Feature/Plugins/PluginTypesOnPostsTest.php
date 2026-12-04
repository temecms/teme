<?php

declare(strict_types=1);

use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * A teme-types file may add fields to core's posts and pages: they are
 * site fields the plugin owns, keyed by ULID and drawn in Details, as the
 * content-types guide says. This path is documented as it is, not grown
 * (issue 856); a plugin's own values belong under searchSection.
 */

beforeEach(function (): void {
    $this->admin = ctAdmin();
    $file = [
        'format' => 'teme-types',
        'version' => 1,
        'types' => [],
        'taxonomies' => [],
        'fields' => [[
            'key' => '01JQ0000000000000000000SRC',
            'type' => 'post',
            'handle' => 'source_note',
            'label' => 'Source note',
            'fieldType' => 'text',
        ]],
        'grants' => [],
    ];
    PluginFixtures::use(PluginFixtures::copy('recipes', files: ['types/teme-types.json' => json_encode($file, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)]));
    $this->switch = function (bool $on): void {
        app()->instance(Elevation::class, new OperatorElevation);
        $on
            ? app(EnablePlugin::class)->execute(new EnablePluginInput('tests/recipes', '1.0.0', [], [], [], (string) $this->admin->id))
            : app(DisablePlugin::class)->execute(new DisablePluginInput('tests/recipes', (string) $this->admin->id));
    };
    $this->handles = fn (string $type): array => array_map(fn ($field): string => $field->handle, app(FieldRegistry::class)->forType($type));
});

afterEach(fn () => PluginFixtures::forget());

it('adds a site field to posts, owned by the plugin, keyed by its ULID and kept outside the plugin’s own values', function (): void {
    ($this->switch)(true);
    $post = lifecycleDraft($this->admin, 'Harbour news');
    $revision = ContentRevision::query()->findOrFail($post->working_revision_id);

    app(SaveDraft::class)->execute(new SaveDraftInput($post->id, 'Harbour news', (array) $revision->document, ['01JQ0000000000000000000SRC' => 'The harbour master'], $post->working_revision_id, (string) $this->admin->id));

    $stored = (array) ContentRevision::query()->findOrFail($post->refresh()->working_revision_id)->fields;

    expect(($this->handles)('post'))->toContain('source_note')
        ->and(($this->handles)('page'))->not->toContain('source_note')
        ->and(DB::table('field_definitions')->where('key', '01JQ0000000000000000000SRC')->value('plugin'))->toBe('tests/recipes')
        ->and($stored['01JQ0000000000000000000SRC'])->toBe('The harbour master')
        ->and(array_filter(array_keys($stored), PluginSearchFields::isPluginKey(...)))->toBe([]);
});

it('takes the field off posts while the plugin is off, keeping each item’s value, and brings it back when it is on', function (): void {
    ($this->switch)(true);
    $post = lifecycleDraft($this->admin, 'Harbour news');
    DB::table('content_revisions')->where('id', $post->working_revision_id)->update(['fields' => json_encode(['01JQ0000000000000000000SRC' => 'The harbour master'])]);

    ($this->switch)(false);

    expect(($this->handles)('post'))->not->toContain('source_note')
        ->and((array) ContentRevision::query()->findOrFail($post->working_revision_id)->fields)->toBe(['01JQ0000000000000000000SRC' => 'The harbour master']);

    ($this->switch)(true);

    expect(($this->handles)('post'))->toContain('source_note');
});
