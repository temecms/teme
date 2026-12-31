<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Visibility;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('fieldnotes');
    PluginRecord::factory()->enabled()->create([
        'name' => 'tests/fieldnotes',
        'code' => 'field-notes',
        'version' => '1.0.0',
        'consent' => ['capabilities' => ['content.read', 'content.write'], 'hosts' => [], 'hooks' => []],
    ]);

    app(PluginRecords::class)->changed();
    $doors = app(PluginDoors::class)->for('tests/fieldnotes', 'field-notes', ['content.read', 'content.write'], []);
    $this->writer = $doors[ContentWriter::class];
    $this->reader = $doors[ContentReader::class];
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($this->editor);
    $this->id = (string) $this->editor->id;

    $this->make = fn (mixed ...$parts): ItemRef => $this->writer->create(new NewItem(...['type' => 'post', 'title' => 'Harbour notes', 'body' => ['type' => 'doc', 'content' => []], ...$parts]), $this->id);
    $this->counts = fn (): array => [Content::query()->count(), ContentRevision::query()->count(), Term::query()->count()];
});

afterEach(function (): void {
    PluginFixtures::forget();
    app(CurrentJobActor::class)->clear();
});

it('changes the terms of the taxonomies named and leaves the others (issue 1305)', function (): void {
    taxonomyTerm('category', 'News');
    taxonomyTerm('category', 'Sea');
    taxonomyTerm('tag', 'Boats');
    taxonomyTerm('tag', 'Ferries');
    $item = ($this->make)(terms: ['category' => ['news'], 'tag' => ['Boats', 'Ferries']]);
    $terms = fn (): array => $this->reader->draft($item->id, $this->id)->terms;

    $this->writer->change($item, new ItemChanges(terms: ['category' => ['sea']]), $this->id);
    expect($terms())->toEqual(['category' => ['sea'], 'tag' => ['boats', 'ferries']]);

    $this->writer->change($item, new ItemChanges(terms: ['tag' => []]), $this->id);
    expect($terms())->toEqual(['category' => ['sea']]);

    $this->writer->change($item, new ItemChanges(terms: []), $this->id);
    expect($terms())->toEqual(['category' => ['sea']]);
});

it('says which value a refusal is about (issue 1298)', function (Closure $write, ?string $key): void {
    ($this->make)(slug: 'taken');
    $before = ($this->counts)();

    try {
        $write->call($this);
        $this->fail('It wasn’t refused.');
    } catch (WriteRefused $refused) {
        expect($refused->key)->toBe($key)
            ->and($refused->reason)->toBe($key === null ? '' : $refused->getMessage())
            ->and(($this->counts)())->toBe($before);
    }
})->with([
    'the address' => [fn () => ($this->make)(slug: 'taken'), 'slug'],
    'the title' => [fn () => ($this->make)(title: str_repeat('a', 5000)), 'title'],
    'a field, by its handle' => [fn () => ($this->make)(fields: ['meta_description' => str_repeat('a', 321)]), 'fields.meta_description'],
    'the language' => [fn () => ($this->make)(language: 'fr'), 'language'],
    'one of its own values' => [fn () => ($this->make)(own: ['keyphrase' => str_repeat('a', 5000)]), 'own'],
    'a value of its own it never declared' => [fn () => ($this->make)(own: ['nothing' => 'x']), 'own'],
    'nothing in particular' => [fn () => $this->writer->create(new NewItem('post', 'x', ['type' => 'doc', 'content' => []]), '999999'), null],
]);

it('puts an existing draft in review, and refuses someone who may not (issue 1299)', function (): void {
    $item = ($this->make)();

    expect($this->writer->submitForReview($item, $this->id)->status)->toBe('review');

    $other = ($this->make)(title: 'Another');
    $contributor = User::factory()->create()->assignRole('contributor');
    $this->actingAs($contributor);

    expect(fn () => $this->writer->submitForReview($other, (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(Content::query()->findOrFail($other->id)->status)->toBe('draft');
});

it('makes an item with the plugin’s own values in one revision (issue 1300)', function (): void {
    $item = ($this->make)(own: ['keyphrase' => 'ferry fares']);

    expect($this->reader->draft($item->id, $this->id)->own)->toBe(['keyphrase' => 'ferry fares'])
        ->and(ContentRevision::query()->where('content_id', $item->id)->count())->toBe(1);
});

it('sets a featured image from a media item’s ID, and refuses one that isn’t there (issue 1301)', function (): void {
    $media = mediaUpload($this->editor, mediaJpeg(), 'harbour.jpg', allowDuplicate: true);
    $image = fn (ItemRef $item): ?string => Content::query()->findOrFail($item->id)->workingRevision->fields[BuiltInFields::FEATURED_IMAGE]['id'] ?? null;

    $item = ($this->make)(featuredImage: (string) $media->id);
    expect($image($item))->toBe((string) $media->id);

    $plain = ($this->make)(title: 'Plain');
    $this->writer->change($plain, new ItemChanges(featuredImage: (string) $media->id), $this->id);
    expect($image($plain))->toBe((string) $media->id);

    $before = ($this->counts)();
    expect(fn () => ($this->make)(featuredImage: '01K5Z0F1ED00000000000000ZZ'))->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);
});

it('makes an item private and public again, and reads which it is (issue 1306)', function (): void {
    $item = ($this->make)(private: true);
    $seen = fn (): string => $this->reader->draft($item->id, $this->id)->visibility;

    expect($seen())->toBe('private');
    $published = $this->writer->publish($item, $this->id);
    expect($published->url)->toBeNull();

    $this->writer->change($item, new ItemChanges(title: 'Still private'), $this->id);
    expect($seen())->toBe('private');

    $this->writer->change($item, new ItemChanges(private: false), $this->id);
    expect($seen())->toBe('public');
});

it('leaves an item behind a password as it is when told it isn’t private', function (): void {
    $item = ($this->make)();
    app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, Visibility::Protected->value, 'open sesame', $this->id));

    $this->writer->change($item, new ItemChanges(private: false), $this->id);
    expect($this->reader->draft($item->id, $this->id)->visibility)->toBe('protected');
});

it('writes nothing when the person may not make an item private', function (): void {
    $contributor = User::factory()->create()->assignRole('contributor');
    $this->actingAs($contributor);
    $before = ($this->counts)();

    expect(fn () => $this->writer->create(new NewItem('post', 'Mine', ['type' => 'doc', 'content' => []], private: true), (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(($this->counts)())->toBe($before);
});
