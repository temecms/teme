<?php

/**
 * Editorial stages a plugin adds to drafts: kept on the item, moved by an
 * Operation that checks the stage's permission, ended by publishing, scheduling,
 * review and the trash, drawn on the lists and in the editor, and brought across
 * from WordPress statuses (issue 972).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\MoveToStageInput;
use App\Domain\Contents\Operations\MoveToStage;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\ApplyImportedStages;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\ApplyImportedStagesInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\ContentStageChanged;
use Tests\Fixtures\Import\ContentImports;
use Tests\Fixtures\Import\ImportRecords;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/** Enables the pitch desk plugin, which adds three stages and gives editors the permission to move drafts to two. */
function stagesEnable(): void
{
    $manifest = app(PluginRegistry::class)->find('tests/pitchdesk')->manifest;

    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/pitchdesk', $manifest->version(), $manifest->capabilities(), [], [], null));
}

/** Moves a draft to a stage, through the real Operation. */
function stagesMove(Content $content, ?string $stage, User $actor): void
{
    app(MoveToStage::class)->execute(new MoveToStageInput($content->id, $stage, (string) $actor->id));
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('pitchdesk');
    stagesEnable();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');
    $this->draft = lifecycleDraft($this->author, 'Tide tables');
});

afterEach(fn () => PluginFixtures::forget());

it('moves a draft into a stage, between stages, and back to a plain draft', function (): void {
    stagesMove($this->draft, 'pitchdesk:pitch', $this->editor);
    expect($this->draft->refresh()->stage)->toBe('pitchdesk:pitch')
        ->and($this->draft->status)->toBe('draft');

    stagesMove($this->draft, 'pitchdesk:later', $this->editor);
    expect($this->draft->refresh()->stage)->toBe('pitchdesk:later');

    stagesMove($this->draft, null, $this->editor);
    expect($this->draft->refresh()->stage)->toBeNull();
});

it('sends ContentStageChanged once, after commit, with where it came from and where it went', function (): void {
    $heard = hkHear(ContentStageChanged::class);

    stagesMove($this->draft, 'pitchdesk:pitch', $this->editor);
    stagesMove($this->draft, 'pitchdesk:pitch', $this->editor);
    stagesMove($this->draft, 'pitchdesk:later', $this->editor);

    expect($heard)->toHaveCount(2)
        ->and([$heard[0]->from, $heard[0]->to])->toBe([null, 'pitchdesk:pitch'])
        ->and([$heard[1]->from, $heard[1]->to])->toBe(['pitchdesk:pitch', 'pitchdesk:later'])
        ->and($heard[1]->item->id)->toBe($this->draft->id);
});

it('writes nothing when the person may not edit the item or lacks the stage’s permission', function (): void {
    $stranger = User::factory()->create()->assignRole('contributor');
    $heard = hkHear(ContentStageChanged::class);

    // Someone who may not edit the draft at all.
    expect(fn () => stagesMove($this->draft, 'pitchdesk:later', $stranger))->toThrow(AuthorizationException::class);

    // The draft's own author may edit it, but the pitch stage needs the plugin's permission, which editors hold and authors do not.
    expect(fn () => stagesMove($this->draft, 'pitchdesk:pitch', $this->author))->toThrow(AuthorizationException::class)
        ->and($this->draft->refresh()->stage)->toBeNull()
        ->and($heard)->toHaveCount(0);

    // A stage that names no permission is open to whoever may edit the draft.
    stagesMove($this->draft, 'pitchdesk:later', $this->author);
    expect($this->draft->refresh()->stage)->toBe('pitchdesk:later');
});

it('refuses a stage no enabled plugin offers, and a stage on an item that is not a draft', function (): void {
    expect(fn () => stagesMove($this->draft, 'pitchdesk:nowhere', $this->editor))->toThrow(ValidationException::class);

    listsPublish($this->draft, $this->editor);

    expect(fn () => stagesMove($this->draft, 'pitchdesk:later', $this->editor))->toThrow(ValidationException::class)
        ->and($this->draft->refresh()->stage)->toBeNull();
});

it('refuses a stage on a published item in the table itself', function (): void {
    listsPublish($this->draft, $this->editor);

    expect(fn () => DB::table('contents')->where('id', $this->draft->id)->update(['stage' => 'pitchdesk:pitch']))->toThrow(QueryException::class);
});

it('ends a stage when the draft is published, scheduled, sent for review or trashed', function (): void {
    $published = lifecycleDraft($this->author, 'Published one');
    $scheduled = lifecycleDraft($this->author, 'Scheduled one');
    $reviewed = lifecycleDraft($this->author, 'Reviewed one');
    $trashed = lifecycleDraft($this->author, 'Trashed one');

    foreach ([$published, $scheduled, $reviewed, $trashed] as $content) {
        stagesMove($content, 'pitchdesk:later', $this->editor);
    }

    listsPublish($published, $this->editor);
    schedFor($scheduled, $this->editor, now()->addDay()->toIso8601String());
    schedSubmit($reviewed, $this->author);
    app(TrashContent::class)->execute(new ContentActionInput($trashed->id, (string) $this->editor->id));

    expect(Content::withTrashed()->whereIn('id', [$published->id, $scheduled->id, $reviewed->id, $trashed->id])->pluck('stage')->filter()->all())->toBe([])
        ->and($published->refresh()->status)->toBe('published')
        ->and($scheduled->refresh()->status)->toBe('scheduled')
        ->and($reviewed->refresh()->status)->toBe('review');
});

it('shows a stage as the draft’s pill on the list, with the stage filter and its counts on the Drafts tab', function (): void {
    $second = lifecycleDraft($this->author, 'Ferry fares');
    $third = lifecycleDraft($this->author, 'Weather');
    stagesMove($this->draft, 'pitchdesk:pitch', $this->editor);
    stagesMove($second, 'pitchdesk:pitch', $this->editor);
    stagesMove($third, 'pitchdesk:later', $this->editor);
    lifecycleDraft($this->author, 'A plain one');

    $page = fn (array $query = []): array => $this->actingAs($this->editor)
        ->get(route('content.index', ['type' => 'posts', 'tab' => 'drafts', ...$query]))
        ->assertOk()
        ->inertiaProps();

    $all = $page();
    $rows = collect($all['rows'])->keyBy('title');

    expect($rows['Tide tables']['stage'])->toMatchArray(['value' => 'pitchdesk:pitch', 'label' => 'Pitch', 'tone' => 'info', 'plugin' => 'Pitch desk', 'on' => true])
        ->and($rows['A plain one']['stage'])->toBeNull()
        ->and(collect($all['stages'])->map(fn (array $stage): array => [$stage['label'], $stage['count']])->all())
        ->toBe([['Pitch', 2], ['Assigned', 0], ['Later', 1]]);

    $pitch = $page(['stage' => 'pitchdesk:pitch']);

    expect(collect($pitch['rows'])->pluck('title')->sort()->values()->all())->toBe(['Ferry fares', 'Tide tables'])
        ->and($pitch['filtered'])->toBeTrue()
        // The filter belongs to Drafts: on another tab it narrows nothing and offers nothing.
        ->and($this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts', 'stage' => 'pitchdesk:pitch']))->inertiaProps()['stages'])->toBe([]);
});

it('keeps a stage whose plugin is off, grey and named as off, and never deletes it', function (): void {
    stagesMove($this->draft, 'pitchdesk:later', $this->editor);
    PluginRecord::query()->where('code', 'pitchdesk')->update(['state' => PluginRecord::DISABLED]);
    app(PluginRecords::class)->changed();

    $page = $this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts', 'tab' => 'drafts']))->assertOk()->inertiaProps();
    $row = collect($page['rows'])->firstWhere('title', 'Tide tables');

    expect($row['stage'])->toMatchArray(['value' => 'pitchdesk:later', 'label' => 'Later', 'on' => false])
        ->and($page['stages'])->toHaveCount(1)
        ->and($page['stages'][0])->toMatchArray(['value' => 'pitchdesk:later', 'on' => false, 'count' => 1])
        ->and($this->draft->refresh()->stage)->toBe('pitchdesk:later')
        // Nothing offers it any more, so no one can move a draft into it; clearing it stays possible.
        ->and(fn () => stagesMove($this->draft, 'pitchdesk:pitch', $this->editor))->toThrow(ValidationException::class);

    stagesMove($this->draft, null, $this->editor);
    expect($this->draft->refresh()->stage)->toBeNull();
});

it('tells the editor the stage and the stages this person may choose', function (): void {
    stagesMove($this->draft, 'pitchdesk:pitch', $this->editor);

    $forEditor = $this->actingAs($this->editor)->get(route('content.edit', ['content' => $this->draft->id]))->assertOk()->inertiaProps()['stages'];
    $forAuthor = $this->actingAs($this->author)->get(route('content.edit', ['content' => $this->draft->id]))->assertOk()->inertiaProps()['stages'];

    expect($forEditor['current']['label'])->toBe('Pitch')
        ->and(array_column($forEditor['choices'], 'value'))->toBe(['pitchdesk:pitch', 'pitchdesk:assigned', 'pitchdesk:later'])
        // The author may edit the draft but holds none of the plugin's permission: only the open stage is theirs to choose.
        ->and(array_column($forAuthor['choices'], 'value'))->toBe(['pitchdesk:later']);
});

it('moves a draft from the editor, and answers a refusal with 403', function (): void {
    $this->actingAs($this->editor)
        ->postJson(route('content.stage', ['content' => $this->draft->id]), ['stage' => 'pitchdesk:assigned'])
        ->assertOk()
        ->assertJsonPath('stages.current.label', 'Assigned');

    $this->actingAs($this->author)
        ->postJson(route('content.stage', ['content' => $this->draft->id]), ['stage' => 'pitchdesk:pitch'])
        ->assertForbidden();

    $this->actingAs($this->editor)
        ->postJson(route('content.stage', ['content' => $this->draft->id]), ['stage' => ''])
        ->assertOk()
        ->assertJsonPath('stages.current', null);

    expect($this->draft->refresh()->stage)->toBeNull();
});

it('gives an imported draft the stage a plugin maps its WordPress status to', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $author = User::factory()->create(['name' => 'Ada Lovelace'])->assignRole('author');
    $companion = importFake()->version('0.4.0');
    $source = importSource();
    ContentImports::person($source->id, $author, 3);
    Cache::put(
        ImportAnalysis::key($source->id),
        SiteAnalysis::fromReport(tiReport(['content_types' => ['post_types' => ['post' => ['counts' => ['pitch' => 1, 'later' => 1, 'assigned' => 1]]], 'post_statuses' => [
            'pitch' => ['label' => 'Pitch', 'internal' => false, 'public' => false, 'protected' => false, 'private' => false],
            'later' => ['label' => 'Later', 'internal' => false, 'public' => false, 'protected' => false, 'private' => false],
            'assigned' => ['label' => 'Assigned', 'internal' => false, 'public' => false, 'protected' => false, 'private' => false],
        ]]], ['plugin_version' => '0.4.0'])['report'], live: true)->toArray(),
        600,
    );

    $run = ContentImports::run($companion, $source, [
        ContentImports::wpItem(12, ['status' => 'pitch', 'slug' => 'tide-tables', 'title' => 'Tide tables']),
        ContentImports::wpItem(13, ['status' => 'later', 'slug' => 'ferry-fares', 'title' => 'Ferry fares']),
        // Mapped by no plugin: a plain draft, as before.
        ContentImports::wpItem(14, ['status' => 'assigned', 'slug' => 'weather', 'title' => 'Weather']),
    ]);
    $stageOf = fn (int $id): ?string => Content::query()->findOrFail(ContentImports::row($source->id, $id)?->teme_id)->stage;

    expect($run->refresh()->state)->toBe(ImportRunState::Finished)
        ->and($stageOf(12))->toBe('pitchdesk:pitch')
        ->and($stageOf(13))->toBe('pitchdesk:later')
        ->and($stageOf(14))->toBeNull();

    // Published on WordPress since: a published item has no stage.
    $this->travel(5)->seconds();
    ContentImports::run($companion, $source, [ContentImports::wpItem(12, ['status' => 'publish', 'slug' => 'tide-tables', 'title' => 'Tide tables', 'modified_gmt' => '2019-06-01 10:00:00'])]);

    expect($stageOf(12))->toBeNull();
});

it('applies the stages to the drafts imported before the plugin was on, once, and leaves other drafts alone', function (): void {
    $source = ImportRecords::source();
    $run = ImportRecords::run($source);
    $imported = lifecycleDraft($this->author, 'Imported pitch');
    $staged = lifecycleDraft($this->author, 'Already staged');
    $other = lifecycleDraft($this->author, 'Written here');
    stagesMove($staged, 'pitchdesk:later', $this->editor);

    foreach ([[$imported, 'pitch'], [$staged, 'pitch']] as [$content, $status]) {
        ImportRecords::entry($source, $run, 'post', (string) $content->id, 'created', ['teme_type' => 'content', 'teme_id' => $content->id, 'source_status' => $status]);
    }

    $admin = User::factory()->create()->assignRole('administrator');
    $given = app(ApplyImportedStages::class)->execute(new ApplyImportedStagesInput('pitchdesk', (string) $admin->id));

    expect($given)->toBe(1)
        ->and($imported->refresh()->stage)->toBe('pitchdesk:pitch')
        ->and($staged->refresh()->stage)->toBe('pitchdesk:later')
        ->and($other->refresh()->stage)->toBeNull()
        ->and(app(ApplyImportedStages::class)->execute(new ApplyImportedStagesInput('pitchdesk', (string) $admin->id)))->toBe(0);
});

it('writes nothing when applying the stages is not allowed', function (): void {
    $source = ImportRecords::source();
    $run = ImportRecords::run($source);
    ImportRecords::entry($source, $run, 'post', '1', 'created', ['teme_type' => 'content', 'teme_id' => $this->draft->id, 'source_status' => 'pitch']);

    expect(fn () => app(ApplyImportedStages::class)->execute(new ApplyImportedStagesInput('pitchdesk', (string) $this->editor->id)))->toThrow(AuthorizationException::class)
        ->and($this->draft->refresh()->stage)->toBeNull();
});

it('reads the import map of the enabled plugins', function (): void {
    expect(app(PluginStages::class)->importedStage('pitch'))->toBe('pitchdesk:pitch')
        ->and(app(PluginStages::class)->importedStage('assigned'))->toBeNull();
});
