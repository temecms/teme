<?php

declare(strict_types=1);

use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * The media library and the site's terms over the management API (issue
 * 1880): found, trashed and deleted; added, renamed and removed.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    Queue::fake();
    ManageApiFixture::on(1000);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->writer = User::factory()->create()->assignRole('author');
    $this->call = function (array $abilities, string $method, string $path, array $body = [], ?User $as = null): TestResponse {
        $secret = ManageApiFixture::key($as ?? $this->editor, $abilities, name: 'Tool '.bin2hex(random_bytes(4)));

        return $this->json($method, '/api/manage/v1/'.$path, $body, ManageApiFixture::headers($secret));
    };
});

it('finds media by its words and kind, a page at a time, the newest first', function (): void {
    $boats = mediaUpload($this->editor, mediaJpeg(), 'Harbour boats.jpg');
    $garden = mediaUpload($this->editor, mediaJpeg(700, 500), 'Garden.jpg');
    DB::table('media')->where('id', $garden->id)->update(['created_at' => now()->addMinute()]);
    $ids = fn (string $query): array => array_column(($this->call)(['media.read'], 'GET', 'media?'.$query)->assertOk()->json('data'), 'id');

    expect($ids(''))->toBe([$garden->id, $boats->id])
        ->and($ids('search=BOATS'))->toBe([$boats->id])
        ->and($ids('kind=video'))->toBe([])
        ->and($ids('trashed=1'))->toBe([]);

    $first = ($this->call)(['media.read'], 'GET', 'media?limit=1');
    expect($first->json('data.0.id'))->toBe($garden->id)
        ->and($ids('limit=1&after='.$first->json('links.next')))->toBe([$boats->id]);
    ($this->call)(['media.read'], 'GET', "media/{$boats->id}")->assertOk()->assertJsonPath('data.width', 1200)->assertJsonPath('data.trashed', false);
    ($this->call)(['media.read'], 'GET', 'media?kind=song')->assertStatus(422)->assertJsonPath('errors.0.parameter', 'kind');
});

it('trashes media, brings it back, and deletes for good only what is in the trash', function (): void {
    $media = mediaUpload($this->editor, mediaJpeg(), 'Boats.jpg');
    $go = fn (string $method, string $path = ''): TestResponse => ($this->call)(['content.trash', 'content.delete'], $method, "media/{$media->id}{$path}");

    $go('DELETE')->assertStatus(422);
    $go('POST', '/trash')->assertOk()->assertJsonPath('data.trashed', true)->assertJsonPath('data.url', null);
    $go('POST', '/restore')->assertOk()->assertJsonPath('data.trashed', false);
    $go('POST', '/trash')->assertOk();
    $go('DELETE')->assertOk()->assertJsonPath('data.deleted', true);
    $go('POST', '/trash')->assertNotFound();
});

it('adds, renames, moves and removes a term; a new name keeps the address', function (): void {
    $add = fn (array $body): array => ($this->call)(['terms.write'], 'POST', 'taxonomies/category/terms', $body)->assertCreated()->json('data');
    $world = $add(['name' => 'World']);
    $africa = $add(['name' => 'Africa', 'parent' => $world['id'], 'description' => 'From Cairo to the Cape.']);
    expect($africa)->toMatchArray(['slug' => 'africa', 'parent' => $world['id'], 'url' => 'http://localhost/category/world/africa/']);

    $change = fn (array $body): TestResponse => ($this->call)(['terms.write'], 'PATCH', "taxonomies/category/terms/{$africa['id']}", $body);
    $change(['name' => 'All of Africa'])->assertOk()->assertJsonPath('data.slug', 'africa')->assertJsonPath('data.parent', $world['id'])->assertJsonPath('data.description', 'From Cairo to the Cape.');
    $change(['parent' => null, 'description' => null])->assertOk()->assertJsonPath('data.parent', null)->assertJsonPath('data.description', null)->assertJsonPath('data.name', 'All of Africa');
    $change([])->assertStatus(422);
    $change(['name' => null])->assertStatus(422)->assertJsonPath('errors.0.parameter', 'name');
    $change(['parent' => $africa['id']])->assertStatus(422)->assertJsonPath('errors.0.parameter', 'parent');

    ($this->call)(['terms.write'], 'DELETE', "taxonomies/category/terms/{$africa['id']}")->assertOk()->assertJsonPath('data.deleted', true);
    ($this->call)(['terms.write'], 'DELETE', "taxonomies/category/terms/{$africa['id']}")->assertNotFound();
    expect(Term::query()->pluck('name')->all())->toBe(['World']);
});

it('refuses a term without a name, a taxonomy the site doesn’t have, and a term sent under another', function (): void {
    $tag = taxonomyTerm('tag', 'Harbour');

    ($this->call)(['terms.write'], 'POST', 'taxonomies/category/terms', [])->assertStatus(422)->assertJsonPath('errors.0.parameter', 'name');
    ($this->call)(['terms.write'], 'POST', 'taxonomies/mood/terms', ['name' => 'x'])->assertNotFound();
    ($this->call)(['terms.write'], 'PATCH', "taxonomies/category/terms/{$tag->id}", ['name' => 'x'])->assertNotFound();
});

it('asks for each ability and the person’s own permission', function (array $abilities, string $method, string $path): void {
    $media = mediaUpload($this->editor, mediaJpeg(), 'Boats.jpg');
    $term = taxonomyTerm('category', 'News');
    $path = str_replace(['MEDIA', 'TERM'], [$media->id, $term->id], $path);

    ($this->call)(['site.read', 'media.write', 'content.write', 'content.publish', 'content.change'], $method, $path, ['name' => 'x'])->assertForbidden();

    // The author may neither manage terms nor touch another person's file.
    if ($method !== 'GET') {
        ($this->call)($abilities, $method, $path, ['name' => 'x'], $this->writer)->assertForbidden()->assertJsonPath('detail', 'The person this key acts as isn’t allowed to do this.');
    }

    expect(DB::table('media')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('terms')->pluck('name')->all())->toBe(['News']);
})->with([
    'find media' => [['media.read'], 'GET', 'media'],
    'read media' => [['media.read'], 'GET', 'media/MEDIA'],
    'trash media' => [['content.trash'], 'POST', 'media/MEDIA/trash'],
    'delete media' => [['content.delete'], 'DELETE', 'media/MEDIA'],
    'add a term' => [['terms.write'], 'POST', 'taxonomies/category/terms'],
    'change a term' => [['terms.write'], 'PATCH', 'taxonomies/category/terms/TERM'],
    'remove a term' => [['terms.write'], 'DELETE', 'taxonomies/category/terms/TERM'],
]);
