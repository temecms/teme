<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Fields\FieldRegistry;
use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\ManageApiSettings;
use App\Domain\ManageApi\Operations\Input\UndoChangeInput;
use App\Domain\ManageApi\Operations\UndoChange;
use App\Domain\Media\Models\Media;
use App\Domain\Notices\NoticeMail;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * What a token or a connected app did, putting it back, and how much it may
 * do in an hour (issue 1880).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Queue::fake();
    ManageApiFixture::on(1000);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->secret = ManageApiFixture::key($this->admin, ApiAbility::values(), name: 'Newsroom app');
    $this->call = fn (string $method, string $path, array $body = []): TestResponse => $this->json($method, '/api/manage/v1/'.$path, $body, ManageApiFixture::headers($this->secret));
    $this->post = fn (string $title = 'Harbour lights', array $with = []): array => ($this->call)('POST', 'items', ['type' => 'post', 'title' => $title, 'html' => '<p>Boats.</p>', ...$with])->assertCreated()->json('data');
    $this->revision = fn (string $id): string => (string) Content::withTrashed()->findOrFail($id)->working_revision_id;
    // What the list would say, the newest first.
    $this->did = fn (): array => DB::table('api_changes')->orderByDesc('created_at')->orderByDesc('id')->get()
        ->map(fn (object $line): string => ChangeKind::from($line->kind)->sentence($line->subject_name, json_decode($line->parts, true)))->all();
    $this->undo = fn (?User $as = null): string => app(UndoChange::class)->execute(new UndoChangeInput((string) DB::table('api_changes')->orderByDesc('created_at')->orderByDesc('id')->value('id'), (string) ($as ?? $this->admin)->id));
    $this->refused = function (string $why): void {
        expect($this->undo)->toThrow(ValidationException::class, $why)
            ->and(DB::table('api_changes')->whereNotNull('undone_at')->count())->toBe(0);
    };
    $this->freezeSecond();
});

afterEach(function (): void {
    // The registries outlive the database's rollback.
    app(ContentTypeRegistry::class)->refreshStored();
    app(FieldRegistry::class)->refreshStored();
});

it('says each thing it did in a sentence, and nothing for what it only read or was refused', function (): void {
    $id = ($this->post)()['id'];
    ($this->call)('GET', 'items/'.$id)->assertOk();
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => ($this->revision)($id), 'title' => 'Boats at dawn'])->assertOk();
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => 'an old one', 'title' => 'Never'])->assertStatus(409);
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => ($this->revision)($id), 'title' => 'Boats', 'html' => '<p>New.</p>'])->assertOk();
    ($this->call)('POST', "items/{$id}/publish", ['based_on' => ($this->revision)($id)])->assertOk();
    ($this->call)('POST', "items/{$id}/trash")->assertOk();
    ($this->call)('DELETE', 'items/'.$id)->assertOk();
    ($this->post)('At once', ['status' => 'published']);

    expect(($this->did)())->toBe([
        'Wrote and published “At once”', 'Deleted “Boats” for good', 'Moved “Boats” to the trash', 'Published “Boats”', 'Changed “Boats”', 'Changed the title of “Boats at dawn”', 'Wrote the draft “Harbour lights”',
    ])->and(DB::table('api_changes')->distinct()->pluck('key_id'))->toHaveCount(1);
});

it('puts back a new post, a change and a publish', function (): void {
    $id = ($this->post)()['id'];
    $first = ($this->revision)($id);
    expect(($this->undo)())->toBe('Wrote the draft “Harbour lights”')->and(Content::withTrashed()->find($id)->trashed())->toBeTrue()
        ->and(($this->did)())->toHaveCount(1);
    ($this->call)('POST', "items/{$id}/restore")->assertOk();

    ($this->call)('PATCH', 'items/'.$id, ['based_on' => $first, 'title' => 'Boats at dawn', 'slug' => 'boats-at-dawn'])->assertOk();
    ($this->undo)();
    $back = Content::query()->findOrFail($id);
    expect(ContentRevision::query()->findOrFail($back->working_revision_id)->title)->toBe('Harbour lights')->and($back->slug)->toBe('harbour-lights')
        // A person put it back, not the app.
        ->and(ContentRevision::query()->findOrFail($back->working_revision_id)->via)->toBeNull();

    ($this->call)('POST', "items/{$id}/publish", ['based_on' => ($this->revision)($id)])->assertOk();
    ($this->undo)();
    expect(Content::query()->findOrFail($id)->status)->toBe('draft');
});

it('puts back what readers saw when it undoes publishing a change', function (): void {
    $id = ($this->post)('Harbour lights', ['status' => 'published'])['id'];
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => ($this->revision)($id), 'title' => 'Wrong'])->assertOk();
    ($this->call)('POST', "items/{$id}/publish", ['based_on' => ($this->revision)($id)])->assertOk();
    expect(Content::query()->findOrFail($id)->title)->toBe('Wrong');

    ($this->undo)();
    $now = Content::query()->findOrFail($id);
    expect($now->title)->toBe('Harbour lights')->and($now->status)->toBe('published');
});

it('puts back an item it took off the site, with the draft that was beside it', function (): void {
    $id = ($this->post)('Harbour lights', ['status' => 'published'])['id'];
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => ($this->revision)($id), 'title' => 'Not ready'])->assertOk();
    ($this->call)('POST', "items/{$id}/unpublish")->assertOk();

    ($this->undo)();
    $now = Content::query()->findOrFail($id);
    expect($now->status)->toBe('published')->and(ContentRevision::query()->findOrFail($now->published_revision_id)->title)->toBe('Harbour lights')
        ->and(ContentRevision::query()->findOrFail($now->working_revision_id)->title)->toBe('Not ready');
});

it('puts back a time it set, one it forgot, a trip to the trash and one out of it', function (): void {
    $id = ($this->post)()['id'];
    $at = now()->addDays(3)->startOfMinute()->toIso8601String();
    ($this->call)('POST', "items/{$id}/publish", ['based_on' => ($this->revision)($id), 'publish_at' => $at])->assertOk();
    ($this->undo)();
    expect(Content::query()->findOrFail($id)->scheduled_for)->toBeNull();

    ($this->call)('POST', "items/{$id}/publish", ['based_on' => ($this->revision)($id), 'publish_at' => $at])->assertOk();
    ($this->call)('POST', "items/{$id}/unschedule")->assertOk();
    ($this->undo)();
    expect(Content::query()->findOrFail($id)->scheduled_for)->not->toBeNull();

    ($this->call)('POST', "items/{$id}/trash")->assertOk();
    ($this->undo)();
    expect(Content::query()->find($id))->not->toBeNull();

    ($this->call)('POST', "items/{$id}/trash")->assertOk();
    ($this->call)('POST', "items/{$id}/restore")->assertOk();
    ($this->undo)();
    expect(Content::query()->find($id))->toBeNull();
});

it('never writes over what someone did since', function (): void {
    $id = ($this->post)()['id'];
    ($this->call)('PATCH', 'items/'.$id, ['based_on' => ($this->revision)($id), 'title' => 'By the app'])->assertOk();
    $now = ContentRevision::query()->findOrFail(($this->revision)($id));
    app(SaveDraft::class)->execute(new SaveDraftInput($id, 'By a person', (array) $now->document, (array) $now->fields, (string) $now->id, (string) $this->admin->id));

    ($this->refused)('It has been changed since, so nothing was undone.');
    expect(ContentRevision::query()->findOrFail(($this->revision)($id))->title)->toBe('By a person');
});

it('undoes a change once, and never what can’t be', function (): void {
    $id = ($this->post)()['id'];
    ($this->undo)();
    expect($this->undo)->toThrow(ValidationException::class, 'undone already');

    ($this->call)('DELETE', 'items/'.$id)->assertOk();
    expect($this->undo)->toThrow(ValidationException::class)->and(DB::table('api_changes')->whereNotNull('undone_at')->count())->toBe(1);
});

it('undoes only for someone who may connect apps', function (): void {
    ($this->post)();
    expect(fn () => ($this->undo)(User::factory()->create()->assignRole('editor')))->toThrow(AuthorizationException::class);
});

it('puts back a picture’s details, and what it added to Media', function (): void {
    Storage::fake('public');
    $file = UploadedFile::fake()->image('boats.png', 40, 30);
    $id = $this->post('/api/manage/v1/media', ['file' => $file], ManageApiFixture::headers($this->secret))->assertCreated()->json('data.id');
    ($this->call)('PATCH', 'media/'.$id, ['alt' => 'Boats', 'credit' => 'Amara Obi'])->assertOk();
    ($this->call)('PATCH', 'media/'.$id, ['alt' => 'Wrong'])->assertOk();
    ($this->undo)();
    expect(Media::query()->findOrFail($id))->alt->toBe('Boats')->credit->toBe('Amara Obi');

    ($this->call)('PATCH', 'media/'.$id, ['alt' => 'By the app'])->assertOk();
    Media::query()->findOrFail($id)->forceFill(['alt' => 'By a person'])->save();
    expect($this->undo)->toThrow(ValidationException::class, 'changed since');

    ($this->call)('POST', "media/{$id}/trash")->assertOk();
    ($this->undo)();
    expect(Media::query()->find($id))->not->toBeNull();
});

it('puts back a category’s name, and removes one it added while nothing is filed under it', function (): void {
    $id = ($this->call)('POST', 'taxonomies/category/terms', ['name' => 'Boats', 'description' => 'Of all sizes'])->assertCreated()->json('data.id');
    ($this->call)('PATCH', "taxonomies/category/terms/{$id}", ['name' => 'Ships', 'description' => null])->assertOk();
    ($this->undo)();
    expect(Term::query()->findOrFail($id))->name->toBe('Boats')->description->toBe('Of all sizes');

    $used = ($this->call)('POST', 'taxonomies/category/terms', ['name' => 'Ferries'])->assertCreated()->json('data.id');
    $line = (string) DB::table('api_changes')->where('subject_id', $used)->value('id');
    ($this->post)('Filed', ['terms' => ['category' => [$used]]]);
    expect(fn () => app(UndoChange::class)->execute(new UndoChangeInput($line, (string) $this->admin->id)))->toThrow(ValidationException::class, 'in use now');

    ($this->call)('POST', 'taxonomies/category/terms', ['name' => 'Tides'])->assertCreated();
    ($this->undo)();
    expect(Term::query()->where('name', 'Tides')->exists())->toBeFalse()->and(Term::query()->whereKey($used)->exists())->toBeTrue();
});

it('puts back how the site is built', function (): void {
    ($this->call)('POST', 'types', ['key' => 'film', 'singular' => 'Film', 'plural' => 'Films', 'segment' => 'films'])->assertCreated();
    ($this->call)('PATCH', 'types/film', ['plural' => 'Movies', 'archive' => true])->assertOk();
    ($this->undo)();
    $structure = fn (): array => collect(($this->call)('GET', 'structure')->json('data.types'))->firstWhere('key', 'film') ?? [];
    expect($structure())->toMatchArray(['plural' => 'Films', 'archive' => false]);

    ($this->call)('POST', 'types/film/fields', ['handle' => 'rating', 'label' => 'Rating', 'kind' => 'text'])->assertCreated();
    ($this->call)('PATCH', 'types/film/fields/rating', ['label' => 'Our rating', 'handle' => 'our_rating'])->assertOk();
    expect(($this->did)()[0])->toBe('Changed the field “Our rating” of Films');
    ($this->undo)();
    $field = collect($structure()['fields'])->firstWhere('handle', 'rating');
    expect($field['label'])->toBe('Rating');

    ($this->call)('DELETE', 'types/film/fields/rating')->assertOk();
    ($this->undo)();
    expect(array_column($structure()['fields'], 'handle'))->toContain('rating');

    ($this->call)('POST', 'taxonomies', ['key' => 'genre', 'singular' => 'Genre', 'plural' => 'Genres', 'segment' => 'genres', 'types' => ['film']])->assertCreated();
    ($this->call)('PATCH', 'taxonomies/genre', ['types' => ['film', 'post']])->assertOk();
    ($this->undo)();
    expect(collect(($this->call)('GET', 'structure')->json('data.taxonomies'))->firstWhere('key', 'genre')['types'])->toBe(['film']);

    foreach (DB::table('api_changes')->whereIn('kind', ['taxonomy.created', 'type.created'])->orderByDesc('id')->pluck('id') as $line) {
        app(UndoChange::class)->execute(new UndoChangeInput((string) $line, (string) $this->admin->id));
    }

    expect($structure())->toBe([]);
});

it('stops an app at its changes an hour, says how long to wait, and tells administrators once', function (): void {
    Notification::fake();
    $version = (int) DB::table('settings')->where('group_key', ManageApiSettings::KEY)->value('version');
    scElevated(fn (): mixed => app(UpdateSettings::class)->execute(new UpdateSettingsInput(ManageApiSettings::KEY, [ManageApiSettings::CHANGES_PER_HOUR => 2], [], [], $version, (string) $this->admin->id)));
    $writer = User::factory()->create()->assignRole('author');

    ($this->post)('One');
    $this->travel(20)->minutes();
    ($this->post)('Two');
    ($this->call)('POST', 'items', ['type' => 'post', 'title' => 'Three', 'html' => '<p>No.</p>'])->assertStatus(429)
        ->assertJsonPath('code', 'too_many_changes')->assertJsonPath('retry_after', 2400)->assertHeader('Retry-After', '2400');
    ($this->call)('POST', 'taxonomies/category/terms', ['name' => 'No'])->assertStatus(429);
    ($this->call)('GET', 'items')->assertOk();

    expect(Content::query()->count())->toBe(2)->and(Term::query()->where('name', 'No')->exists())->toBeFalse();
    Notification::assertSentToTimes($this->admin, NoticeMail::class, 1);
    Notification::assertNotSentTo($writer, NoticeMail::class);

    // An undo is a person's: no brake holds it. The first leaves the hour, and makes room for one.
    ($this->undo)();
    $this->travel(41)->minutes();
    ($this->post)('Three');
    ($this->call)('POST', 'items', ['type' => 'post', 'title' => 'Four', 'html' => '<p>No.</p>'])->assertStatus(429);
});

it('keeps what a site’s tokens could do when it is updated, and starts a site without any at 200', function (): void {
    $update = function (): int {
        Schema::drop('api_changes');
        (require database_path('migrations/2027_12_31_102100_record_what_apps_change.php'))->up();
        app()->forgetScopedInstances();
        Cache::flush();

        return ManageApiSettings::changesPerHour();
    };

    expect($update())->toBe(5000)->and(ManageApiSettings::perMinute())->toBe(1000);

    DB::table('api_keys')->update(['revoked_at' => now()]);
    DB::table('settings')->where('group_key', ManageApiSettings::KEY)->update(['overrides' => '{}']);
    expect($update())->toBe(200);
});

it('forgets what an app did after half a year', function (): void {
    ($this->post)();
    $this->travel(181)->days();
    ($this->post)('Newer');
    $this->artisan('teme:apps:prune')->assertSuccessful();

    expect(($this->did)())->toBe(['Wrote the draft “Newer”']);
});
