<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Types\CoreTypes;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * Items that exist, over the management API (issues 1878, 1880): found,
 * read, changed, published, trashed and deleted as the key's person, never
 * past what the key or the person may do, and never over someone's work.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Queue::fake();
    ManageApiFixture::on(1000);
    $this->editor = User::factory()->create(['name' => 'Eda Editor'])->assignRole('editor');
    $this->writer = User::factory()->create(['name' => 'Ada Writer'])->assignRole('author');
    $this->other = User::factory()->create(['name' => 'Olu Other'])->assignRole('author');
    $this->call = function (array $abilities, string $method, string $path, array $body = [], ?User $as = null): TestResponse {
        static $keys = [];
        $as ??= $this->editor;
        $name = $as->id.':'.implode(',', $abilities);
        $keys[$name] ??= ManageApiFixture::key($as, $abilities, name: 'Tool '.count($keys).' '.Str::random(6));

        return $this->json($method, '/api/manage/v1/'.$path, $body, ManageApiFixture::headers($keys[$name]));
    };
    $this->full = ['content.read', 'content.change', 'content.publish', 'content.trash', 'content.delete'];
});

/** A Tiptap body of one paragraph. */
function miBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

it('finds items by title, state, author and term, a page at a time, the last changed first', function (): void {
    $news = taxonomyTerm('category', 'News');
    $boats = pageArticle($this->writer, 'Boats come home', categories: [$news]);
    $draft = lifecycleDraft($this->other, 'Boats, a draft');
    lifecycleDraft($this->other, 'Gardens');
    $titles = fn (string $query): array => array_column(($this->call)(['content.read'], 'GET', 'items?'.$query)->assertOk()->json('data'), 'title');

    expect($titles('search=boats'))->toEqualCanonicalizing(['Boats come home', 'Boats, a draft'])
        ->and($titles('status=draft'))->toEqualCanonicalizing(['Boats, a draft', 'Gardens'])
        ->and($titles('author='.$this->writer->id))->toBe(['Boats come home'])
        ->and($titles('term='.$news->id))->toBe(['Boats come home'])
        ->and($titles('type=page'))->toBe([]);

    DB::table('contents')->where('id', $draft->id)->update(['updated_at' => now()->addMinute()]);
    $first = ($this->call)(['content.read'], 'GET', 'items?limit=2')->assertOk();
    $second = ($this->call)(['content.read'], 'GET', 'items?limit=2&after='.$first->json('links.next'))->assertOk();
    expect($first->json('data.0.id'))->toBe($draft->id)
        ->and($first->json('data'))->toHaveCount(2)
        ->and($second->json('data'))->toHaveCount(1)
        ->and($second->json('links.next'))->toBeNull()
        ->and($boats->id)->toBeIn([...array_column($first->json('data'), 'id'), ...array_column($second->json('data'), 'id')]);
});

it('refuses a search it can’t make, naming what is wrong', function (string $query, string $field): void {
    ($this->call)(['content.read'], 'GET', 'items?'.$query)->assertStatus(422)->assertJsonPath('errors.0.parameter', $field);
})->with([
    ['type=nothing', 'type'], ['status=lost', 'status'], ['limit=500', 'limit'], ['limit=0', 'limit'], ['author=me', 'author'], ['after=xx', 'after'], ['language=xx', 'language'], ['search[]=a', 'search'],
]);

it('gives a writer their own drafts and what readers see, and nobody else’s draft, private or trashed item', function (): void {
    $mine = lifecycleDraft($this->writer, 'Mine');
    $theirs = lifecycleDraft($this->other, 'Theirs');
    $live = pageArticle($this->other, 'Live');
    $private = pageArticle($this->other, 'Private');
    DB::table('contents')->where('id', $private->id)->update(['visibility' => 'private']);
    $as = fn (string $path): TestResponse => ($this->call)(['content.read'], 'GET', $path, as: $this->writer);

    expect(array_column($as('items')->json('data'), 'title'))->toEqualCanonicalizing(['Mine', 'Live']);
    $as("items/{$mine->id}")->assertOk()->assertJsonPath('data.may_edit', true);
    $as("items/{$live->id}")->assertOk()->assertJsonPath('data.may_edit', false);
    $as("items/{$theirs->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    $as("items/{$private->id}")->assertNotFound();
    $as('items/'.strtolower((string) Str::ulid()))->assertNotFound();
});

it('gives someone who may not edit a live item its published words, never the ones being written', function (): void {
    $live = pageArticle($this->other, 'Live');
    ($this->call)($this->full, 'PATCH', "items/{$live->id}", ['based_on' => $live->working_revision_id, 'title' => 'A secret title'])->assertOk()->assertJsonPath('data.has_unpublished_changes', true);

    ($this->call)(['content.read'], 'GET', "items/{$live->id}", as: $this->writer)->assertOk()
        ->assertJsonPath('data.title', 'Live')
        ->assertJsonPath('data.has_unpublished_changes', false)
        ->assertJsonMissing(['title' => 'A secret title']);
    ($this->call)(['content.read'], 'GET', "items/{$live->id}/revisions", as: $this->writer)->assertForbidden();
    ($this->call)(['content.read'], 'GET', "items/{$live->id}")->assertJsonPath('data.title', 'A secret title');
});

it('never shows or touches a region of the theme', function (): void {
    $region = lifecycleDraft($this->editor, 'Sidebar');
    DB::table('contents')->where('id', $region->id)->update(['type' => CoreTypes::REGION, 'slug' => 'default--sidebar']);

    expect(($this->call)(['content.read'], 'GET', 'items')->json('data'))->toBe([]);
    ($this->call)(['content.read'], 'GET', "items/{$region->id}")->assertNotFound();
    ($this->call)($this->full, 'PATCH', "items/{$region->id}", ['based_on' => $region->working_revision_id, 'title' => 'x'])->assertNotFound();
    ($this->call)($this->full, 'POST', "items/{$region->id}/trash")->assertNotFound();
});

it('changes only what it names, as a revision marked with the key', function (): void {
    $news = taxonomyTerm('category', 'News');
    $sport = taxonomyTerm('category', 'Sport');
    $tag = taxonomyTerm('tag', 'Harbour');
    $item = pagePublish($this->editor, 'Boats', [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Old words.']]]], [], [$news->id, $tag->id], null);

    $answer = ($this->call)($this->full, 'PATCH', "items/{$item->id}", [
        'based_on' => $item->working_revision_id,
        'terms' => ['category' => [$sport->id]],
        'fields' => ['meta_description' => 'The fleet returns.'],
    ])->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.has_unpublished_changes', true);

    $read = ($this->call)(['content.read'], 'GET', "items/{$item->id}")->json('data');
    $now = Content::query()->findOrFail($item->id);
    expect($answer->json('data.revision'))->toBe($now->working_revision_id)
        ->and($now->published_revision_id)->toBe($item->published_revision_id)
        ->and($read['title'])->toBe('Boats')
        ->and($read['text'])->toContain('Old words.')
        ->and(array_column($read['terms']['category'], 'name'))->toBe(['Sport'])
        ->and(array_column($read['terms']['tag'], 'name'))->toBe(['Harbour'])
        ->and($read['fields']['meta_description'])->toBe('The fleet returns.')
        ->and((string) DB::table('content_revisions')->where('id', $now->working_revision_id)->value('via'))->toStartWith('api:Tool');
});

it('takes a new body as a document or as HTML', function (): void {
    $item = lifecycleDraft($this->editor, 'Boats');
    $first = ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $item->working_revision_id, 'body' => miBody('From a document.')])->assertOk();
    expect(($this->call)(['content.read'], 'GET', "items/{$item->id}")->json('data.text'))->toContain('From a document.');

    ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $first->json('data.revision'), 'html' => '<p>From <strong>HTML</strong>.</p>'])->assertOk();
    expect(($this->call)(['content.read'], 'GET', "items/{$item->id}")->json('data.text'))->toContain('From HTML.');
});

it('refuses a change made from an older revision, saves nothing, and says which one is current', function (): void {
    $item = lifecycleDraft($this->editor, 'Boats');
    $old = $item->working_revision_id;
    $now = ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $old, 'title' => 'A person’s title'])->json('data.revision');
    $count = DB::table('content_revisions')->count();

    foreach ([['PATCH', '', ['title' => 'Mine']], ['POST', '/publish', []], ['POST', "/revisions/{$old}/restore", []]] as [$method, $path, $body]) {
        ($this->call)($this->full, $method, "items/{$item->id}{$path}", ['based_on' => $old, ...$body])
            ->assertStatus(409)->assertJsonPath('code', 'changed')->assertJsonPath('revision', $now);
    }

    expect(DB::table('content_revisions')->count())->toBe($count)
        ->and(Content::query()->findOrFail($item->id))->title->toBe('A person’s title')->status->toBe('draft');
});

it('keeps the text as it was when the address in the same change is refused', function (): void {
    lifecycleDraft($this->editor, 'Taken');
    $item = lifecycleDraft($this->editor, 'Boats');

    ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $item->working_revision_id, 'title' => 'New', 'slug' => 'taken'])
        ->assertStatus(422)->assertJsonPath('errors.0.parameter', 'slug');

    expect(Content::query()->findOrFail($item->id))->title->toBe('Boats')->working_revision_id->toBe($item->working_revision_id);
});

it('asks for each ability, and leaves a key made before 5.0 able to create only', function (array $abilities, string $method, string $path, array $body, string $missing): void {
    $item = str_contains($path, 'live') ? pageArticle($this->editor, 'Boats') : lifecycleDraft($this->editor, 'Boats');
    $before = DB::table('contents')->where('id', $item->id)->first();

    ($this->call)($abilities, $method, str_replace(['draft', 'live'], $item->id, $path), $body === [] ? [] : ['based_on' => $item->working_revision_id, ...$body])
        ->assertForbidden()->assertJsonPath('detail', "This key wasn’t given the {$missing} ability.");

    expect(DB::table('contents')->where('id', $item->id)->first())->toEqual($before);
})->with([
    'read, with an old key' => [['site.read', 'content.write', 'content.publish'], 'GET', 'items/draft', [], 'content.read'],
    'find, with an old key' => [['site.read', 'content.write', 'content.publish'], 'GET', 'items', [], 'content.read'],
    'change, with an old key' => [['content.write', 'content.publish'], 'PATCH', 'items/draft', ['title' => 'x'], 'content.change'],
    'publish, with an old key' => [['content.write', 'content.publish'], 'POST', 'items/draft/publish', ['x' => 1], 'content.change'],
    'publish, without it' => [['content.change'], 'POST', 'items/draft/publish', ['x' => 1], 'content.publish'],
    'unpublish' => [['content.change'], 'POST', 'items/live/unpublish', [], 'content.publish'],
    'the address of a live item' => [['content.change'], 'PATCH', 'items/live', ['slug' => 'elsewhere'], 'content.publish'],
    'trash' => [['content.change', 'content.publish'], 'POST', 'items/draft/trash', [], 'content.trash'],
    'trash a live item' => [['content.trash'], 'POST', 'items/live/trash', [], 'content.publish'],
    'delete' => [['content.trash'], 'DELETE', 'items/draft', [], 'content.delete'],
]);

it('does no more than the person may, whatever the key was given', function (): void {
    $theirs = pageArticle($this->other, 'Theirs');
    $before = DB::table('contents')->where('id', $theirs->id)->first();

    foreach ([['PATCH', '', ['title' => 'x']], ['POST', '/publish', []], ['POST', '/unpublish', []], ['POST', '/trash', []]] as [$method, $path, $body]) {
        ($this->call)($this->full, $method, "items/{$theirs->id}{$path}", ['based_on' => $theirs->working_revision_id, ...$body], $this->writer)
            ->assertForbidden()->assertJsonPath('detail', 'The person this key acts as isn’t allowed to do this.');
    }

    expect(DB::table('contents')->where('id', $theirs->id)->first())->toEqual($before);
});

it('publishes, schedules, forgets the schedule and unpublishes', function (): void {
    $item = lifecycleDraft($this->editor, 'Boats');
    $at = now()->addDay()->startOfMinute();
    $go = fn (string $path, array $body = []): TestResponse => ($this->call)($this->full, 'POST', "items/{$item->id}/{$path}", $body)->assertOk();

    $go('publish', ['based_on' => $item->working_revision_id, 'publish_at' => $at->utc()->format('Y-m-d\TH:i:s\Z')])
        ->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.scheduled_for', $at->utc()->format('Y-m-d\TH:i:s\Z'));
    $go('unschedule')->assertJsonPath('data.status', 'draft')->assertJsonPath('data.scheduled_for', null);
    $go('publish', ['based_on' => $item->working_revision_id])->assertJsonPath('data.status', 'published')->assertJsonPath('data.has_unpublished_changes', false);
    expect($go('unpublish')->json('data'))->status->toBe('draft')->url->toBeNull();

    ($this->call)($this->full, 'POST', "items/{$item->id}/publish", ['based_on' => $item->working_revision_id, 'publish_at' => 'tomorrow'])
        ->assertStatus(422)->assertJsonPath('errors.0.parameter', 'publish_at');
});

it('lists the revisions and brings an older one back, leaving what is live', function (): void {
    $item = pageArticle($this->editor, 'First');
    $first = $item->working_revision_id;
    $second = ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $first, 'title' => 'Second'])->json('data.revision');
    $revisions = ($this->call)(['content.read'], 'GET', "items/{$item->id}/revisions")->assertOk()->json('data');

    expect($revisions[0])->id->toBe($second)->is_working->toBeTrue()->is_published->toBeFalse()
        ->and(($this->call)(['content.read'], 'GET', "items/{$item->id}/revisions/{$first}")->json('data.title'))->toBe('First');

    ($this->call)($this->full, 'POST', "items/{$item->id}/revisions/{$first}/restore", ['based_on' => $second])->assertOk()->assertJsonPath('data.title', 'First');
    $now = Content::query()->findOrFail($item->id);
    expect($now->published_revision_id)->toBe($item->published_revision_id)
        ->and((string) DB::table('content_revisions')->where('id', $now->working_revision_id)->value('via'))->toStartWith('api:Tool')
        ->and((string) DB::table('content_revisions')->where('id', $now->working_revision_id)->value('restored_from_id'))->toBe($first);

    $elsewhere = lifecycleDraft($this->editor, 'Another')->working_revision_id;
    ($this->call)($this->full, 'POST', "items/{$item->id}/revisions/{$elsewhere}/restore", ['based_on' => $now->working_revision_id])->assertNotFound();
    ($this->call)(['content.read'], 'GET', "items/{$item->id}/revisions/{$elsewhere}")->assertNotFound();
});

it('trashes, brings back, and deletes for good only what is in the trash', function (): void {
    $item = lifecycleDraft($this->editor, 'Boats');
    $go = fn (string $method, string $path = ''): TestResponse => ($this->call)($this->full, $method, "items/{$item->id}{$path}");

    $go('DELETE')->assertStatus(422);
    $go('POST', '/restore')->assertStatus(422);
    $go('POST', '/trash')->assertOk()->assertJsonPath('data.status', 'trash');
    expect(($this->call)(['content.read'], 'GET', 'items?status=trash')->json('data.0.id'))->toBe($item->id)
        ->and(($this->call)(['content.read'], 'GET', 'items')->json('data'))->toBe([]);
    ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $item->working_revision_id, 'title' => 'x'])->assertStatus(422);
    $go('POST', '/restore')->assertOk()->assertJsonPath('data.status', 'draft');
    $go('POST', '/trash')->assertOk();
    $go('DELETE')->assertOk()->assertJsonPath('data.deleted', true);

    expect(DB::table('contents')->where('id', $item->id)->exists())->toBeFalse();
    $go('GET')->assertNotFound();
});

it('names what is wrong with a change, and saves nothing', function (array $body, string $field): void {
    $item = lifecycleDraft($this->editor, 'Boats');
    ($this->call)($this->full, 'PATCH', "items/{$item->id}", ['based_on' => $item->working_revision_id, ...$body])->assertStatus(422)->assertJsonPath('errors.0.parameter', $field);

    expect(Content::query()->findOrFail($item->id)->working_revision_id)->toBe($item->working_revision_id);
})->with([
    'nothing to change' => [[], 'title'],
    'no revision' => [['based_on' => null, 'title' => 'x'], 'based_on'],
    'a title that isn’t text' => [['title' => 5], 'title'],
    'both bodies' => [['body' => miBody('a'), 'html' => '<p>b</p>'], 'body'],
    'an unknown field' => [['fields' => ['nothing' => 1]], 'fields.nothing'],
    'an unknown term' => [['terms' => ['category' => ['01zzzzzzzzzzzzzzzzzzzzzzzz']]], 'terms.category'],
    'an unknown author' => [['author' => 999999], 'author'],
]);
