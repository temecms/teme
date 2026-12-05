<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CheckpointDraft;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CheckpointDraftInput;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\RestoreRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\RestoreRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\SaveWarnings;
use App\Domain\Fields\Field;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Fields\Types\NumberField;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Import\ImportMode;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\BeforeSave;
use Teme\Contracts\Content\BeforeSaveChange;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\SaveDraftValues;
use Teme\Contracts\Content\SaveWarning;
use Teme\Contracts\Hooks\HookRefused;
use Teme\Contracts\Hooks\Veto;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

const BSC_RATING = '01K6A0P1CE000000000000BC01';

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app(FieldRegistry::class)->register(new Field(BSC_RATING, 'rating', 'Rating', 'Out of five.', new NumberField, ['post'], '0.2.0'));

    $this->author = User::factory()->create()->assignRole('author');
    $this->draftInput = fn (string $title, array $fields = []): CreateDraftInput => new CreateDraftInput(
        type: 'post',
        title: $title,
        document: ['type' => 'doc', 'content' => []],
        fields: $fields,
        actorId: (string) $this->author->id,
    );
    $this->saveInput = fn (Content $content, string $title, array $fields = [], string $kind = 'save', ?string $via = null): SaveDraftInput => new SaveDraftInput(
        contentId: $content->id,
        title: $title,
        document: ['type' => 'doc', 'content' => []],
        fields: $fields,
        expectedRevisionId: $content->refresh()->working_revision_id,
        actorId: (string) $this->author->id,
        kind: $kind,
        via: $via,
    );
    $this->changer = fn (string $owner = 'acme/one') => hkSubscriber($owner, ['content.write']);
});

/**
 * The working revision's fields of an item, as stored.
 *
 * @return array<string, mixed>
 */
function bscFields(Content $content): array
{
    return (array) ContentRevision::query()->whereKey($content->refresh()->working_revision_id)->value('fields');
}

it('stores the title and field a plugin changed on a new draft, and says what it changed', function (): void {
    hkRecordFaults();
    ($this->changer)()->on(BeforeSaveChange::class, fn (SaveDraftValues $values, BeforeSaveChange $hook): SaveDraftValues => $values
        ->withTitle($values->title.' (reviewed)')
        ->withField(BSC_RATING, 4));

    $content = app(CreateDraft::class)->execute(($this->draftInput)('Harbour walk'));

    expect($content->title)->toBe('Harbour walk (reviewed)')
        ->and(bscFields($content)[BSC_RATING])->toEqual(4)
        ->and(app(SaveWarnings::class)->take())->toBe(['acme/one changed: Title, Rating.'])
        ->and(hkFaults())->toBe([]);
});

it('stores the title and field a plugin changed on a saved draft', function (): void {
    $content = app(CreateDraft::class)->execute(($this->draftInput)('Harbour walk'));
    $seen = [];
    ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values, BeforeSaveChange $hook) use (&$seen): SaveDraftValues {
        $seen = [$hook->itemId, $hook->type, $hook->kind, $hook->actorId, $values->title];

        return $values->withField(BSC_RATING, 5);
    });

    app(SaveDraft::class)->execute(($this->saveInput)($content, 'Harbour walk, again'));

    expect(bscFields($content)[BSC_RATING])->toEqual(5)
        ->and($content->title)->toBe('Harbour walk, again')
        ->and($seen)->toBe([$content->id, 'post', 'save', (string) $this->author->id, 'Harbour walk, again'])
        ->and(app(SaveWarnings::class)->take())->toBe(['acme/one changed: Rating.']);
});

it('chains two plugins’ changes in listener order, each given what the one before returned', function (): void {
    ($this->changer)('acme/one')->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withField(BSC_RATING, 2));
    ($this->changer)('acme/two')->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values
        ->withField(BSC_RATING, (int) $values->fields[BSC_RATING] + 1)
        ->withTitle('Chained'));

    $content = app(CreateDraft::class)->execute(($this->draftInput)('Start'));

    expect($content->title)->toBe('Chained')
        ->and(bscFields($content)[BSC_RATING])->toEqual(3)
        ->and(app(SaveWarnings::class)->take())->toBe(['acme/one changed: Rating. acme/two changed: Title, Rating.']);
});

it('drops the change of a plugin that fails, answers the wrong type or runs over its time, keeps the earlier value, and records each', function (): void {
    hkRecordFaults();
    ($this->changer)('acme/one')->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withField(BSC_RATING, 3));
    ($this->changer)('acme/two')->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => throw new RuntimeException('Reviews are down.'));
    ($this->changer)('acme/three')->on(BeforeSaveChange::class, fn (SaveDraftValues $values): string => 'Not values');
    ($this->changer)('acme/four')->on(BeforeSaveChange::class, function (SaveDraftValues $values): SaveDraftValues {
        usleep(300_000);

        return $values->withTitle('Too late');
    });

    $content = app(CreateDraft::class)->execute(($this->draftInput)('Kept'));

    expect($content->title)->toBe('Kept')
        ->and(bscFields($content)[BSC_RATING])->toEqual(3)
        ->and(array_column(hkFaults(), 'id'))->toBe([
            'acme/two#BeforeSaveChange#1',
            'acme/three#BeforeSaveChange#1',
            'acme/four#BeforeSaveChange#1',
        ])
        ->and(app(SaveWarnings::class)->take())->toBe(['acme/one changed: Rating.']);
});

it('refuses a change that breaks a field’s rules with core’s own message, and writes nothing', function (): void {
    ($this->changer)()->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withField(BSC_RATING, 'lots'));

    expect(fn () => app(CreateDraft::class)->execute(($this->draftInput)('Refused by core')))
        ->toThrow(fn (ValidationException $failure) => expect($failure->errors()[BSC_RATING][0] ?? '')->toContain('must be a number'));

    expect(Content::query()->count())->toBe(0)
        ->and(app(SaveWarnings::class)->take())->toBe([]);
});

it('refuses a changed title longer than core allows, and writes nothing', function (): void {
    $content = app(CreateDraft::class)->execute(($this->draftInput)('Short'));
    ($this->changer)()->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withTitle(str_repeat('t', 600)));

    expect(fn () => app(SaveDraft::class)->execute(($this->saveInput)($content, 'Short, saved')))
        ->toThrow(ValidationException::class);

    expect($content->refresh()->title)->toBe('Short')
        ->and(ContentRevision::query()->where('content_id', $content->id)->count())->toBe(1);
});

it('is not asked for a checkpoint, an AI suggestion, a plugin’s own write, an import run, a publish or a schedule', function (): void {
    $content = app(CreateDraft::class)->execute(($this->draftInput)('Quiet'));
    $asked = 0;
    ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$asked): SaveDraftValues {
        $asked++;

        return $values->withTitle('Never stored');
    });

    app(SaveDraft::class)->execute(($this->saveInput)($content, 'Quiet', kind: 'checkpoint'));
    app(SaveDraft::class)->execute(($this->saveInput)($content, 'Quiet', kind: 'ai'));
    app(SaveDraft::class)->execute(($this->saveInput)($content, 'Quiet', via: 'acme/one'));
    app(PublishRevision::class)->execute(new PublishRevisionInput($content->id, $content->refresh()->working_revision_id, (string) User::factory()->create()->assignRole('editor')->id));

    $later = app(CreateDraft::class)->execute(new CreateDraftInput('post', 'Later', ['type' => 'doc', 'content' => []], [], (string) $this->author->id, via: 'acme/one'));
    app(SchedulePublication::class)->execute(new SchedulePublicationInput(
        contentId: $later->id,
        revisionId: $later->working_revision_id,
        action: 'publish',
        runAt: now()->addDay()->toAtomString(),
        actorId: (string) $this->author->id,
    ));

    $source = ImportSource::query()->create([
        'address' => 'https://old.example', 'api_root' => 'https://old.example/wp-json/', 'user_name' => 'ada',
        'credential' => 'abcd EFGH 1234 ijkl MNOP 5678', 'plugin_version' => '0.2.0', 'api_version' => 1, 'probed_at' => now(),
    ]);
    $run = ImportRun::query()->create([
        'source_id' => $source->id, 'kind' => ImportRunKind::Full, 'state' => ImportRunState::Running, 'phase' => 'users',
        'phase_token' => strtolower((string) Str::ulid()), 'high_water_at' => now(), 'started_at' => now(),
    ]);
    app(ImportMode::class)->during($run->id, fn () => app(CreateDraft::class)->execute(($this->draftInput)('Imported')));

    expect($asked)->toBe(0)
        ->and(Content::query()->where('title', 'Never stored')->exists())->toBeFalse()
        ->and(app(HookDispatcher::class)->wants(BeforeSaveChange::class))->toBeTrue();
});

it('is not asked for a restore, which brings back exactly what was there', function (): void {
    $content = app(CreateDraft::class)->execute(($this->draftInput)('First'));
    $first = $content->working_revision_id;
    docSave($content, $this->author, ['type' => 'doc', 'content' => []], title: 'Second');
    $asked = 0;
    ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$asked): SaveDraftValues {
        $asked++;

        return $values->withTitle('Never stored');
    });

    app(RestoreRevision::class)->execute(new RestoreRevisionInput($content->id, (string) $first, (string) $this->author->id));

    expect($asked)->toBe(0)
        ->and($content->refresh()->title)->toBe('First');
});

it('refuses a plugin without content.write the change hook', function (): void {
    expect(fn () => hkSubscriber('acme/one', ['content.read'])->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values))
        ->toThrow(HookRefused::class);
});

it('writes nothing and asks no plugin when authorization fails', function (): void {
    $content = app(CreateDraft::class)->execute(($this->draftInput)('Theirs'));
    $stranger = User::factory()->create();
    $asked = 0;
    ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$asked): SaveDraftValues {
        $asked++;

        return $values->withTitle('Never stored');
    });

    expect(fn () => app(CreateDraft::class)->execute(new CreateDraftInput('post', 'Refused', ['type' => 'doc', 'content' => []], [], (string) $stranger->id)))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveDraft::class)->execute(new SaveDraftInput($content->id, 'Refused', ['type' => 'doc', 'content' => []], [], $content->working_revision_id, (string) $stranger->id)))
        ->toThrow(AuthorizationException::class);

    expect($asked)->toBe(0)
        ->and(Content::query()->count())->toBe(1)
        ->and($content->refresh()->title)->toBe('Theirs');
});

it('runs the listener with no transaction open, and sends ContentSaved with the changed values after commit', function (): void {
    // RefreshDatabase holds a transaction open around each test, so compare with the level the test starts at.
    $outside = DB::transactionLevel();
    $levels = [];
    ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$levels): SaveDraftValues {
        $levels[] = DB::transactionLevel();

        return $values->withTitle('Changed before commit')->withField(BSC_RATING, 4);
    });
    $heard = hkHear(ContentSaved::class);

    app(CreateDraft::class)->execute(($this->draftInput)('As typed'));

    /** @var ContentSaved $saved */
    $saved = $heard[0];

    expect($levels)->toBe([$outside])
        ->and($saved->item->title)->toBe('Changed before commit')
        ->and((array) ContentRevision::query()->whereKey($saved->revisionId)->value('fields'))->toHaveKey(BSC_RATING, 4);
});

it('shows what a plugin changed on the toast of a draft created from the list', function (): void {
    ($this->changer)()->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withField(BSC_RATING, 4));

    $segment = app(ContentTypeRegistry::class)->get('post')->segment;

    $this->actingAs($this->author)
        ->post(route('content.store', ['type' => $segment]), ['title' => 'Listed and changed'])
        ->assertInertiaFlash('toast.message', 'acme/one changed: Rating.');
});

describe('a plugin’s own writes', function (): void {
    beforeEach(function (): void {
        PluginFixtures::use('writer');
        PluginRecord::factory()->enabled()->create([
            'name' => 'tests/writer',
            'code' => 'writer',
            'version' => '1.0.0',
            'consent' => ['capabilities' => ['content.read', 'content.write'], 'hosts' => [], 'hooks' => []],
        ]);
    });

    afterEach(fn () => PluginFixtures::forget());

    it('are never changed, for a create or a change', function (): void {
        Date::setTestNow('2026-11-15 12:00:00');
        $editor = User::factory()->create()->assignRole('editor');
        $this->actingAs($editor);
        $asked = 0;
        ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$asked): SaveDraftValues {
            $asked++;

            return $values->withTitle('Never stored');
        });
        $writer = app(PluginDoors::class)->for('tests/writer', 'writer', ['content.write'], [])[ContentWriter::class];

        $item = $writer->create(new NewItem('post', 'First', ['type' => 'doc', 'content' => []]), (string) $editor->id);
        $writer->change($item, new ItemChanges(title: 'Second'), (string) $editor->id);

        expect($asked)->toBe(0);

        Date::setTestNow();
    });
});

describe('the editor’s Save draft', function (): void {
    beforeEach(function (): void {
        $this->item = app(CreateDraft::class)->execute(($this->draftInput)('Harbour walk'));
        edSave($this->item->id, $this->author, ['type' => 'doc', 'content' => []], title: 'Harbour walk, typed');
    });

    it('lets plugins change the autosave it gathers, outside any transaction, and says so', function (): void {
        $outside = DB::transactionLevel();
        $levels = [];
        ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values, BeforeSaveChange $hook) use (&$levels): SaveDraftValues {
            $levels[] = [DB::transactionLevel(), $hook->kind, $values->title];

            return $values->withField(BSC_RATING, 4);
        });

        $this->actingAs($this->author)
            ->postJson(route('content.checkpoint', ['content' => $this->item->id]), ['asked' => true])
            ->assertOk()
            ->assertJsonPath('warnings', ['acme/one changed: Rating.'])
            ->assertJsonPath('stored.title', 'Harbour walk, typed')
            ->assertJsonPath('stored.fields.'.BSC_RATING, 4);

        expect($levels)->toBe([[$outside, 'save', 'Harbour walk, typed']])
            ->and(bscFields($this->item)[BSC_RATING])->toEqual(4)
            ->and($this->item->refresh()->title)->toBe('Harbour walk, typed');
    });

    it('is never asked for the timed checkpoint, leaving the page, or an autosave', function (): void {
        $asked = 0;
        ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values) use (&$asked): SaveDraftValues {
            $asked++;

            return $values->withTitle('Never stored');
        });

        // An autosave, then a checkpoint the person didn't press: the timed one, and the one leaving the page sends.
        edSave($this->item->id, $this->author, ['type' => 'doc', 'content' => []], title: 'Typed again');
        $this->actingAs($this->author)
            ->postJson(route('content.checkpoint', ['content' => $this->item->id]))
            ->assertOk()
            ->assertJsonPath('warnings', [])
            ->assertJsonPath('stored', null);
        edSave($this->item->id, $this->author, ['type' => 'doc', 'content' => []], basedOn: $this->item->refresh()->working_revision_id, title: 'Typed once more');
        app(CheckpointDraft::class)->execute(new CheckpointDraftInput($this->item->id, (string) $this->author->id));

        expect($asked)->toBe(0)
            ->and($this->item->refresh()->title)->toBe('Typed once more');
    });

    it('saves a newer autosave as typed, and says nothing, when it is no longer the one plugins were shown', function (): void {
        ($this->changer)()->on(BeforeSaveChange::class, function (SaveDraftValues $values): SaveDraftValues {
            // Someone types again while the plugin is asked.
            DB::table('content_autosaves')->where('content_id', $this->item->id)->update(['title' => 'Typed meanwhile']);

            return $values->withField(BSC_RATING, 4);
        });

        app(CheckpointDraft::class)->execute(new CheckpointDraftInput($this->item->id, (string) $this->author->id, asked: true));

        expect($this->item->refresh()->title)->toBe('Typed meanwhile')
            ->and(bscFields($this->item))->not->toHaveKey(BSC_RATING)
            ->and(app(SaveWarnings::class)->take())->toBe([]);
    });
});

it('gives one save one budget across its change and its check', function (): void {
    hkRecordFaults();
    foreach (['acme/one', 'acme/two'] as $owner) {
        ($this->changer)($owner)->on(BeforeSaveChange::class, function (SaveDraftValues $values): SaveDraftValues {
            usleep(200_000);

            return $values;
        });
    }
    hkSubscriber('acme/three')->on(BeforeSave::class, function (): ?Veto {
        usleep(200_000);

        return null;
    });
    hkSubscriber('acme/four')->on(BeforeSave::class, fn (): Veto => new Veto('Asked past the save’s budget.'));

    $content = app(CreateDraft::class)->execute(($this->draftInput)('Within budget'));

    expect($content->title)->toBe('Within budget')
        ->and(array_column(hkFaults(), 'id'))->toBe(['acme/four#BeforeSave#1']);
});

it('lets no sentence from a refused save reach a later save’s notice', function (): void {
    ($this->changer)()->on(BeforeSaveChange::class, fn (SaveDraftValues $values): SaveDraftValues => $values->withField(BSC_RATING, 'lots'));
    hkSubscriber('acme/two')->on(BeforeSave::class, fn (): SaveWarning => new SaveWarning('This ad code looks incomplete.'));
    $kept = app(CreateDraft::class)->execute(new CreateDraftInput('post', 'Kept', ['type' => 'doc', 'content' => []], [BSC_RATING => 2], (string) $this->author->id, via: 'acme/one'));

    expect(fn () => app(CreateDraft::class)->execute(($this->draftInput)('Refused by core')))->toThrow(ValidationException::class);

    app(SaveDraft::class)->execute(($this->saveInput)($kept, 'Kept, by the assistant', [BSC_RATING => 2], kind: 'ai'));

    expect(app(SaveWarnings::class)->take())->toBe([]);
});
