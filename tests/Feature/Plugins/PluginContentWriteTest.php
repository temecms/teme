<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentReview;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\JobActor;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Media\MediaRef;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Writer\Writer;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('writer');

    $this->enable = fn (array $capabilities = ['content.read', 'content.write']): PluginRecord => PluginRecord::factory()->enabled()->create([
        'name' => 'tests/writer',
        'code' => 'writer',
        'version' => '1.0.0',
        'consent' => [
            'capabilities' => $capabilities,
            'hosts' => [],
            'hooks' => [],
        ],
    ]);

    $this->door = fn (array $capabilities = ['content.write']): ContentWriter => app(PluginDoors::class)
        ->for('tests/writer', 'writer', $capabilities, [])[ContentWriter::class];

    $this->counts = fn (): array => [
        'contents' => Content::query()->count(),
        'revisions' => ContentRevision::query()->count(),
    ];
});

afterEach(function (): void {
    PluginFixtures::forget();
    app(CurrentJobActor::class)->clear();
});

it('offers ContentWriter only when content.write is granted, and a plugin asking for it without that grant fails to start', function (): void {
    $doors = app(PluginDoors::class);
    $granted = $doors->for('tests/writer', 'writer', ['content.read', 'content.write'], []);
    $without = $doors->for('tests/writer', 'writer', ['content.read'], []);

    expect($granted[ContentWriter::class])->toBeInstanceOf(ContentWriter::class)
        ->and($without)->not->toHaveKey(ContentWriter::class);

    ($this->enable)(['content.read']);
    app(PluginLoader::class)->load();

    expect(app(LoadedPlugins::class)->running())->not->toHaveKey('tests/writer');
});

it('starts a granted writer plugin with ContentWriter', function (): void {
    ($this->enable)();
    app(PluginLoader::class)->load();
    $plugin = app(LoadedPlugins::class)->running()['tests/writer'] ?? null;

    expect($plugin)->toBeInstanceOf(Writer::class)
        ->and($plugin?->writer)->toBeInstanceOf(ContentWriter::class);
});

it('creates a draft with title, body, fields, terms and featured image, authored by the person, via the plugin', function (): void {
    $editor = User::factory()->create(['name' => 'Ada'])->assignRole('editor');
    $this->actingAs($editor);
    $media = mediaUpload($editor, mediaJpeg(), 'harbour.jpg', allowDuplicate: true);
    $category = taxonomyTerm('category', 'News');
    $writer = ($this->door)();

    $item = $writer->create(new NewItem(
        type: 'post',
        title: 'Harbour notes',
        body: ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello']]]]],
        fields: ['seo_title' => 'Harbour SEO'],
        terms: ['category' => ['news']],
        featuredImage: new MediaRef(
            (string) $media->id,
            $media->kind,
            $media->mime_type,
            $media->original_filename,
            $media->title,
            $media->size_bytes,
            $media->width,
            $media->height,
        ),
    ), (string) $editor->id);

    $content = Content::query()->findOrFail($item->id);
    $revision = $content->workingRevision;

    expect($item)->toBeInstanceOf(ItemRef::class)
        ->and($item->title)->toBe('Harbour notes')
        ->and($item->status)->toBe('draft')
        ->and($content->author_id)->toBe($editor->id)
        ->and($revision->author_id)->toBe($editor->id)
        ->and($revision->via)->toBe('writer')
        ->and($revision->fields[BuiltInFields::SEO_TITLE])->toBe('Harbour SEO')
        ->and($revision->fields[BuiltInFields::FEATURED_IMAGE]['id'])->toBe((string) $media->id)
        ->and($revision->terms)->toBe([(string) $category->id]);
});

it('changes an item by saving a new revision through the plugin', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();
    $item = $writer->create(new NewItem('post', 'First', ['type' => 'doc', 'content' => []]), (string) $editor->id);
    $before = ContentRevision::query()->count();

    $changed = $writer->change($item, new ItemChanges(title: 'Second', body: ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'More']]]]]), (string) $editor->id);
    $revision = Content::query()->findOrFail($changed->id)->workingRevision;

    expect($changed->title)->toBe('Second')
        ->and(ContentRevision::query()->count())->toBe($before + 1)
        ->and($revision->via)->toBe('writer')
        ->and($revision->title)->toBe('Second');
});

it('publishes and schedules for an editor, and refuses both for a contributor', function (): void {
    Date::setTestNow('2026-11-15 12:00:00');
    $editor = User::factory()->create()->assignRole('editor');
    $contributor = User::factory()->create()->assignRole('contributor');
    $writer = ($this->door)();
    $this->actingAs($editor);

    $toPublish = $writer->create(new NewItem('post', 'Ready', ['type' => 'doc', 'content' => []]), (string) $editor->id);
    $published = $writer->publish($toPublish, (string) $editor->id);

    expect($published->status)->toBe('published');

    $toSchedule = $writer->create(new NewItem('post', 'Later', ['type' => 'doc', 'content' => []]), (string) $editor->id);
    $scheduled = $writer->schedule($toSchedule, new DateTimeImmutable('2026-11-16 09:00:00'), (string) $editor->id);

    expect($scheduled->status)->toBe('scheduled');

    $this->actingAs($contributor);
    $theirs = $writer->create(new NewItem('post', 'Mine', ['type' => 'doc', 'content' => []]), (string) $contributor->id);
    $before = ($this->counts)();

    expect(fn () => $writer->publish($theirs, (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(fn () => $writer->schedule($theirs, new DateTimeImmutable('2026-11-16 10:00:00'), (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and(Content::query()->findOrFail($theirs->id)->status)->toBe('draft');
});

it('takes a published item back to a draft for an editor, and refuses an author who may not, writing nothing', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $contributor = User::factory()->create()->assignRole('contributor');
    $writer = ($this->door)();
    $this->actingAs($editor);
    $item = $writer->publish($writer->create(new NewItem('post', 'Live', ['type' => 'doc', 'content' => []]), (string) $editor->id), (string) $editor->id);

    $this->actingAs($contributor);
    $before = ($this->counts)();

    expect(fn () => $writer->unpublish($item, (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and(Content::query()->findOrFail($item->id)->status)->toBe('published');

    $this->actingAs($editor);
    $draft = $writer->unpublish($item, (string) $editor->id);

    expect($draft->status)->toBe('draft')
        ->and($draft->url)->toBeNull()
        ->and(Content::query()->findOrFail($item->id)->status)->toBe('draft')
        ->and(fn () => $writer->unpublish($draft, (string) $editor->id))->toThrow(WriteRefused::class, 'Only a published item can be reverted to a draft.');
});

it('uses an existing term by name', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $category = taxonomyTerm('category', 'Harbour News');
    $writer = ($this->door)();

    $item = $writer->create(new NewItem(
        type: 'post',
        title: 'By name',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Harbour News']],
    ), (string) $editor->id);

    expect(Content::query()->findOrFail($item->id)->workingRevision->terms)->toBe([(string) $category->id]);
});

it('refuses a term the site lacks to a plugin without terms.write, naming it, and writes nothing (issue 820)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();
    $before = [Term::query()->count(), ...($this->counts)()];
    $create = fn () => $writer->create(new NewItem(
        type: 'post',
        title: 'New term',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Fresh Harbour']],
    ), (string) $editor->id);

    expect($create)->toThrow(WriteRefused::class, 'The site has no “Fresh Harbour”, and this plugin may not add it: it doesn’t ask for terms.write.')
        ->and([Term::query()->count(), ...($this->counts)()])->toBe($before);
});

it('creates a missing term by name for a plugin written for kit 1, without terms.write (issue 820)', function (): void {
    PluginFixtures::forget();
    PluginFixtures::use(PluginFixtures::copy('writer', ['requires' => ['teme' => '^1.30']]));
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);

    ($this->door)()->create(new NewItem(
        type: 'post',
        title: 'New term',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Fresh Harbour']],
    ), (string) $editor->id);

    expect(Term::query()->where('taxonomy', 'category')->where('name', 'Fresh Harbour')->exists())->toBeTrue();
});

it('creates a missing term by name through CreateTerm', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)(['content.write', 'terms.write']);
    $before = Term::query()->count();

    $item = $writer->create(new NewItem(
        type: 'post',
        title: 'New term',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Fresh Harbour']],
    ), (string) $editor->id);

    $term = Term::query()->where('taxonomy', 'category')->where('name', 'Fresh Harbour')->first();

    expect($term)->not->toBeNull()
        ->and(Term::query()->count())->toBe($before + 1)
        ->and(Content::query()->findOrFail($item->id)->workingRevision->terms)->toBe([(string) $term->id]);
});

it('rolls back a new term when the draft is refused', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)(['content.write', 'terms.write']);
    $before = ($this->counts)();
    $termsBefore = Term::query()->count();

    expect(fn () => $writer->create(new NewItem(
        type: 'nope',
        title: 'Bad type',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Orphan Term']],
    ), (string) $editor->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and(Term::query()->count())->toBe($termsBefore)
        ->and(Term::query()->where('name', 'Orphan Term')->exists())->toBeFalse();
});

it('refuses creating a term when the person may not, and writes nothing', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $this->actingAs($contributor);
    $writer = ($this->door)(['content.write', 'terms.write']);
    $before = ($this->counts)();
    $termsBefore = Term::query()->count();

    expect(fn () => $writer->create(new NewItem(
        type: 'post',
        title: 'No terms',
        body: ['type' => 'doc', 'content' => []],
        terms: ['category' => ['Forbidden New']],
    ), (string) $contributor->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and(Term::query()->count())->toBe($termsBefore);
});

it('refuses when a contributor’s request asks to act for an administrator, and writes nothing', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $admin = User::factory()->create()->assignRole('administrator');
    $writer = ($this->door)();
    $before = ($this->counts)();
    $this->actingAs($contributor);

    expect(fn () => $writer->create(new NewItem('post', 'Hijack', ['type' => 'doc', 'content' => []]), (string) $admin->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);
});

it('writes for the person in CurrentJobActor, refuses another, and refuses when the holder is cleared', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $admin = User::factory()->create()->assignRole('administrator');
    $writer = ($this->door)();
    $holder = app(CurrentJobActor::class);
    $holder->set(JobActor::person($contributor->id));

    $item = $writer->create(new NewItem('post', 'From job', ['type' => 'doc', 'content' => []]), (string) $contributor->id);
    $before = ($this->counts)();

    expect($item->title)->toBe('From job')
        ->and(fn () => $writer->create(new NewItem('post', 'Hijack', ['type' => 'doc', 'content' => []]), (string) $admin->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);

    $holder->clear();

    expect(fn () => $writer->create(new NewItem('post', 'After clear', ['type' => 'doc', 'content' => []]), (string) $contributor->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);
});

it('writes nothing on every refusal', function (string $case): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();
    $ok = $writer->create(new NewItem('post', 'Anchor', ['type' => 'doc', 'content' => []]), (string) $editor->id);
    $before = ($this->counts)();
    $heard = false;
    app(HookDispatcher::class)->subscriber('tests/listener', ['content.read'], ['ContentSaved'])
        ->on(ContentSaved::class, function () use (&$heard): void {
            $heard = true;
        });

    $run = match ($case) {
        'no person' => fn () => $writer->create(new NewItem('post', 'X', ['type' => 'doc', 'content' => []]), ''),
        'abc' => fn () => $writer->create(new NewItem('post', 'X', ['type' => 'doc', 'content' => []]), 'abc'),
        'unknown person' => fn () => $writer->create(new NewItem('post', 'X', ['type' => 'doc', 'content' => []]), '999999'),
        'no permission' => function () use ($writer): void {
            $stranger = User::factory()->create();
            $this->actingAs($stranger);
            $writer->create(new NewItem('post', 'X', ['type' => 'doc', 'content' => []]), (string) $stranger->id);
        },
        'unknown type' => fn () => $writer->create(new NewItem('nope', 'X', ['type' => 'doc', 'content' => []]), (string) $editor->id),
        'invalid fields' => fn () => $writer->create(new NewItem('post', 'X', ['type' => 'doc', 'content' => []], fields: ['not_a_field' => 'x']), (string) $editor->id),
        'not tip tap' => fn () => $writer->create(new NewItem('post', 'X', ['html' => '<p>no</p>']), (string) $editor->id),
        'change without permission' => function () use ($writer, $ok): void {
            $stranger = User::factory()->create();
            $this->actingAs($stranger);
            $writer->change($ok, new ItemChanges(title: 'Hijack'), (string) $stranger->id);
        },
    };

    expect($run)->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and($heard)->toBeFalse()
        ->and(Content::query()->findOrFail($ok->id)->title)->toBe('Anchor');
})->with([
    'no person',
    'abc',
    'unknown person',
    'no permission',
    'unknown type',
    'invalid fields',
    'not tip tap',
    'change without permission',
]);

it('creates an item straight into review, where the review queue lists it', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();

    $item = $writer->create(new NewItem('post', 'Waiting', ['type' => 'doc', 'content' => []], intoReview: true), (string) $editor->id);

    expect($item->status)->toBe('review')
        ->and(Content::query()->findOrFail($item->id)->status)->toBe('review')
        ->and(ContentReview::query()->where('content_id', $item->id)->whereNull('decided_at')->exists())->toBeTrue();
});

it('writes nothing when an item into review is refused', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();
    $before = ($this->counts)();

    expect(fn () => $writer->create(new NewItem('nope', 'Refused', ['type' => 'doc', 'content' => []], intoReview: true), (string) $editor->id))
        ->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);
});

it('changes only the taxonomies it names, and clears one given an empty list (issue 1305)', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $news = taxonomyTerm('category', 'News');
    $boats = taxonomyTerm('category', 'Boats');
    $tides = taxonomyTerm('tag', 'Tides');
    $writer = ($this->door)();
    $terms = fn (string $id): array => Content::query()->findOrFail($id)->workingRevision->terms;
    $item = $writer->create(new NewItem('post', 'Harbour', ['type' => 'doc', 'content' => []], terms: ['category' => ['news'], 'tag' => ['tides']]), (string) $editor->id);

    $writer->change($item, new ItemChanges(terms: ['category' => ['boats']]), (string) $editor->id);
    expect($terms($item->id))->toEqualCanonicalizing([(string) $boats->id, (string) $tides->id]);

    $writer->change($item, new ItemChanges(terms: []), (string) $editor->id);
    expect($terms($item->id))->toEqualCanonicalizing([(string) $boats->id, (string) $tides->id]);

    $writer->change($item, new ItemChanges(terms: ['tag' => []]), (string) $editor->id);
    expect($terms($item->id))->toBe([(string) $boats->id])->not->toContain((string) $news->id);
});

it('names the value a refusal is about, a field by its handle (issue 1298)', function (Closure $write, string $key): void {
    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor);
    $writer = ($this->door)();
    $writer->create(new NewItem('post', 'Taken', ['type' => 'doc', 'content' => []], slug: 'taken'), (string) $editor->id);

    try {
        $write($writer, (string) $editor->id);
        $this->fail('Nothing was refused.');
    } catch (WriteRefused $refused) {
        expect($refused->key)->toBe($key)->and($refused->reason)->toBe($refused->getMessage())->not->toBe('');
    }
})->with([
    'an address already used' => [fn ($writer, string $id) => $writer->create(new NewItem('post', 'Other', ['type' => 'doc', 'content' => []], slug: 'taken'), $id), 'slug'],
    'a title too long' => [fn ($writer, string $id) => $writer->create(new NewItem('post', str_repeat('a', 600), ['type' => 'doc', 'content' => []]), $id), 'title'],
    'a field’s value' => [fn ($writer, string $id) => $writer->create(new NewItem('post', 'Other', ['type' => 'doc', 'content' => []], fields: ['seo_title' => ['not', 'text']]), $id), 'fields.seo_title'],
]);
