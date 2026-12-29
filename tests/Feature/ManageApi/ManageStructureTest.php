<?php

declare(strict_types=1);

use App\Domain\Fields\FieldRegistry;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * Content types, fields and taxonomies over the management API (issue 1880).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Queue::fake();
    ManageApiFixture::on(1000);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->call = function (string $method, string $path, array $body = [], array $abilities = ['structure.write'], ?User $as = null): TestResponse {
        $secret = ManageApiFixture::key($as ?? $this->admin, $abilities, name: 'Tool '.bin2hex(random_bytes(4)));

        return $this->json($method, '/api/manage/v1/'.$path, $body, ManageApiFixture::headers($secret));
    };
    $this->film = ['key' => 'film', 'singular' => 'Film', 'plural' => 'Films', 'segment' => 'films'];
});

afterEach(function (): void {
    // The registries outlive the database's rollback.
    app(ContentTypeRegistry::class)->refreshStored();
    app(FieldRegistry::class)->refreshStored();
});

it('reads every type with its fields, and every taxonomy, and never a region', function (): void {
    $answer = ($this->call)('GET', 'structure', abilities: ['content.read'])->assertOk()->json('data');
    $post = collect($answer['types'])->firstWhere('key', 'post');

    expect(array_column($answer['types'], 'key'))->toContain('post', 'page')->not->toContain('region')
        ->and($post['editable'])->toBeFalse()
        ->and(array_column($post['fields'], 'handle'))->toContain('meta_description')
        ->and(collect($answer['taxonomies'])->firstWhere('key', 'category'))->toMatchArray(['hierarchical' => true, 'editable' => false]);
});

it('adds a type, changes only what is named, and deletes it while it is empty', function (): void {
    ($this->call)('POST', 'types', [...$this->film, 'archive' => true, 'taxonomies' => ['category']])->assertCreated()
        ->assertJsonPath('data.editable', true)->assertJsonPath('data.supports', ['seo', 'excerpt', 'featured_image'])->assertJsonPath('data.archive', true);
    ($this->call)('PATCH', 'types/film', ['plural' => 'Movies'])->assertOk()
        ->assertJsonPath('data.plural', 'Movies')->assertJsonPath('data.singular', 'Film')->assertJsonPath('data.taxonomies', ['category'])->assertJsonPath('data.archive', true);

    expect(app(ContentTypeRegistry::class)->get('film')->plural)->toBe('Movies');

    $draft = lifecycleDraft($this->admin, 'The Remains', 'film');
    ($this->call)('DELETE', 'types/film')->assertStatus(422);
    expect(app(ContentTypeRegistry::class)->has('film'))->toBeTrue();

    $draft->forceDelete();
    DB::table('content_counts')->where('type', 'film')->delete();
    ($this->call)('DELETE', 'types/film')->assertOk()->assertJsonPath('data.deleted', true);
    ($this->call)('DELETE', 'types/film')->assertNotFound();
});

it('adds a field, changes it, removes it and brings it back', function (): void {
    ($this->call)('POST', 'types', $this->film)->assertCreated();
    $handles = fn (TestResponse $answer): array => array_values(array_intersect(array_column($answer->json('data.fields'), 'handle'), ['rating']));

    $added = ($this->call)('POST', 'types/film/fields', ['handle' => 'rating', 'label' => 'Rating', 'kind' => 'select', 'settings' => ['choices' => [['value' => 'good', 'label' => 'Good'], ['value' => 'bad', 'label' => 'Bad']]]])->assertCreated();
    expect(collect($added->json('data.fields'))->firstWhere('handle', 'rating'))->toMatchArray(['label' => 'Rating', 'kind' => 'select', 'required' => false, 'editable' => true])
        ->and(collect($added->json('data.fields'))->firstWhere('handle', 'rating')['choices'][0])->toBe(['value' => 'good', 'label' => 'Good']);

    $changed = ($this->call)('PATCH', 'types/film/fields/rating', ['label' => 'Our rating', 'required' => true])->assertOk();
    expect(collect($changed->json('data.fields'))->firstWhere('handle', 'rating'))->toMatchArray(['label' => 'Our rating', 'required' => true, 'kind' => 'select']);

    $removed = ($this->call)('DELETE', 'types/film/fields/rating')->assertOk();
    expect($handles($removed))->toBe([])->and($removed->json('data.removed_fields'))->toBe(['rating']);
    ($this->call)('DELETE', 'types/film/fields/rating')->assertNotFound();

    $back = ($this->call)('POST', 'types/film/fields/rating/restore')->assertOk();
    expect($handles($back))->toBe(['rating'])->and($back->json('data.removed_fields'))->toBe([]);
});

it('adds a taxonomy with its types, changes it, and deletes it', function (): void {
    ($this->call)('POST', 'types', $this->film)->assertCreated();
    ($this->call)('POST', 'taxonomies', ['key' => 'genre', 'singular' => 'Genre', 'plural' => 'Genres', 'segment' => 'genres', 'hierarchical' => true, 'types' => ['film']])->assertCreated()
        ->assertJsonPath('data.types', ['film'])->assertJsonPath('data.hierarchical', true);
    ($this->call)('PATCH', 'taxonomies/genre', ['plural' => 'Kinds'])->assertOk()->assertJsonPath('data.plural', 'Kinds')->assertJsonPath('data.types', ['film']);
    ($this->call)('PATCH', 'taxonomies/genre', ['types' => []])->assertOk()->assertJsonPath('data.types', []);
    ($this->call)('DELETE', 'taxonomies/genre')->assertOk();

    expect(app(TaxonomyRegistry::class)->has('genre'))->toBeFalse();
});

it('refuses what it can’t do, naming it', function (string $method, string $path, array $body, int $status, ?string $field): void {
    $answer = ($this->call)($method, $path, $body)->assertStatus($status);

    if ($field !== null) {
        expect(array_column($answer->json('errors'), 'parameter'))->toContain($field);
    }
})->with([
    'a type with no name' => ['POST', 'types', ['key' => 'film'], 422, null],
    'a value of the wrong kind' => ['POST', 'types', ['key' => 'film', 'singular' => 5], 422, 'key'],
    'who may work on it' => ['POST', 'types', ['key' => 'film', 'permissions' => 'own'], 422, 'permissions'],
    'a type of Teme’s own' => ['PATCH', 'types/post', ['plural' => 'News'], 422, 'key'],
    'deleting one of Teme’s own' => ['DELETE', 'types/post', [], 422, 'key'],
    'a type that isn’t there' => ['PATCH', 'types/nothing', ['plural' => 'x'], 404, null],
    'the theme’s regions' => ['POST', 'types/region/fields', ['handle' => 'x', 'label' => 'x', 'kind' => 'text'], 404, null],
    'nothing to change' => ['PATCH', 'types/post', [], 422, 'singular'],
    'a field with no kind' => ['POST', 'types/post/fields', ['handle' => 'x', 'label' => 'x'], 422, 'kind'],
    'a field of Teme’s own' => ['PATCH', 'types/post/fields/meta_description', ['label' => 'x'], 422, 'field'],
    'a field that isn’t there' => ['DELETE', 'types/post/fields/nothing', [], 404, null],
    'a taxonomy of Teme’s own' => ['DELETE', 'taxonomies/category', [], 422, 'key'],
    'a taxonomy for an unknown type' => ['POST', 'taxonomies', ['key' => 'genre', 'singular' => 'Genre', 'plural' => 'Genres', 'segment' => 'genres', 'types' => ['nothing']], 422, 'types'],
]);

it('asks for structure.write, and for a person who may change types', function (string $method, string $path, array $body): void {
    $others = ['site.read', 'content.read', 'content.write', 'content.change', 'content.publish', 'content.delete', 'terms.write'];
    ($this->call)($method, $path, $body, $others)->assertForbidden()->assertJsonPath('detail', 'This key wasn’t given the structure.write ability.');

    $editor = User::factory()->create()->assignRole('editor');
    ($this->call)($method, $path, $body, as: $editor)->assertForbidden()->assertJsonPath('detail', 'The person this key acts as isn’t allowed to do this.');
})->with([
    'add a type' => ['POST', 'types', ['key' => 'film', 'singular' => 'Film', 'plural' => 'Films', 'segment' => 'films']],
    'add a field' => ['POST', 'types/post/fields', ['handle' => 'mood', 'label' => 'Mood', 'kind' => 'text']],
    'add a taxonomy' => ['POST', 'taxonomies', ['key' => 'genre', 'singular' => 'Genre', 'plural' => 'Genres', 'segment' => 'genres']],
]);
