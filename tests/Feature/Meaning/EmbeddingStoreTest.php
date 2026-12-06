<?php

declare(strict_types=1);

use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Jobs\SyncSpaceIndex;
use App\Domain\Meaning\SpaceState;
use App\Domain\Meaning\Store\MeaningTables;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearRequest;
use Tests\Fixtures\Meaning\Pgvector;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Pgvector::install();
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('editor');
    $this->store = app(EmbeddingStore::class);
    // Stores an item's vector in a space, from its published revision, as the index does.
    $this->put = function (int $spaceId, $content, array $vector, string $language = 'en'): void {
        $this->store->put($spaceId, $content->id, $language, (string) $content->type, hash('sha256', $content->id, true), (string) $content->published_revision_id, $vector);
    };
    $this->ids = fn (array $hits): array => array_map(fn (NearHit $hit): string => $hit->contentId, $hits);
});

it('is available once the tables are made, and making them again changes nothing', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);

    $this->store->ensure();
    $this->store->ensure();

    expect($this->store->available())->toBeTrue()
        ->and(MeaningTables::exist())->toBeTrue()
        ->and($this->store->space($space->id))->toEqual($space);
});

it('makes the tables in the migration where pgvector is installed', function (): void {
    DB::statement('DROP TABLE content_embeddings');
    DB::statement('DROP TABLE embedding_spaces');
    $migration = require database_path('migrations/2027_12_20_100000_create_embedding_tables.php');

    $migration->up();
    $migration->up();

    expect(MeaningTables::exist())->toBeTrue();
});

it('opens a space as the one being built, with its own index, and names it as plugins see it', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 1536, 1);

    expect($space->state)->toBe(SpaceState::Building)
        ->and($space->name())->toBe('openai:text-embedding-3-small:1536:r1')
        ->and($this->store->buildingSpace())->toEqual($space)
        ->and($this->store->activeSpace())->toBeNull()
        ->and($this->store->openSpace('openai', 'text-embedding-3-small', 1536, 1)->id)->toBe($space->id)
        ->and(SyncSpaceIndex::isBuilt($space->id))->toBeTrue();
});

it('keeps one space active and one building, retiring the one before', function (): void {
    $first = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $this->store->setState($first->id, SpaceState::Active);
    $second = $this->store->openSpace('voyageai', 'voyage-3.5', 4, 1);
    $third = $this->store->openSpace('cohere', 'embed-v4.0', 5, 1);

    expect($this->store->activeSpace()?->id)->toBe($first->id)
        ->and($this->store->buildingSpace()?->id)->toBe($third->id)
        ->and($this->store->space($second->id)?->state)->toBe(SpaceState::Retired)
        ->and(array_map(fn ($space): int => $space->id, $this->store->writableSpaces()))->toBe([$first->id, $third->id]);

    $this->store->setState($third->id, SpaceState::Active);

    expect($this->store->activeSpace()?->id)->toBe($third->id)
        ->and($this->store->space($first->id)?->state)->toBe(SpaceState::Retired)
        ->and(DB::table('embedding_spaces')->where('id', $first->id)->value('retired_at'))->not->toBeNull()
        ->and($this->store->openSpace('openai', 'text-embedding-3-small', 3, 1)->state)->toBe(SpaceState::Building)
        ->and(DB::table('embedding_spaces')->where('id', $first->id)->value('retired_at'))->toBeNull();
});

it('names the spaces retired before a time, oldest id first, leaving out those retired since and those not retired', function (): void {
    $old = $this->store->openSpace('openai', 'a', 3, 1);
    $this->store->setState($old->id, SpaceState::Retired);
    $older = $this->store->openSpace('openai', 'b', 3, 1);
    $this->store->setState($older->id, SpaceState::Retired);
    $recent = $this->store->openSpace('openai', 'c', 3, 1);
    $this->store->setState($recent->id, SpaceState::Retired);
    $active = $this->store->openSpace('openai', 'd', 3, 1);
    $this->store->setState($active->id, SpaceState::Active);
    $building = $this->store->openSpace('openai', 'e', 3, 1);
    DB::update("UPDATE embedding_spaces SET retired_at = now() - interval '9 days' WHERE id = ?", [$old->id]);
    DB::update("UPDATE embedding_spaces SET retired_at = now() - interval '30 days' WHERE id = ?", [$older->id]);
    DB::update("UPDATE embedding_spaces SET retired_at = now() - interval '2 days' WHERE id = ?", [$recent->id]);
    // A space that was retired and opened again is building, its retired_at cleared; one stamped by hand is still not retired.
    DB::update("UPDATE embedding_spaces SET retired_at = now() - interval '30 days' WHERE id = ?", [$building->id]);

    expect($this->store->retiredBefore(now()->subDays(7)))->toBe([$old->id, $older->id])
        ->and($this->store->retiredBefore(new DateTimeImmutable('-1 day', new DateTimeZone('Pacific/Auckland'))))->toBe([$old->id, $older->id, $recent->id])
        ->and($this->store->retiredBefore(now()->subYear()))->toBe([]);
});

it('refuses a second active space at the database too', function (): void {
    $one = $this->store->openSpace('openai', 'a', 3, 1);
    $this->store->setState($one->id, SpaceState::Active);
    $two = $this->store->openSpace('openai', 'b', 3, 1);

    expect(fn () => DB::transaction(fn () => DB::update("UPDATE embedding_spaces SET state = 'active' WHERE id = ?", [$two->id])))
        ->toThrow(QueryException::class, 'embedding_spaces_one_active');
});

it('stores, replaces and reads back an item’s vector and the hash it was made from', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat crew launched at dawn.');

    ($this->put)($space->id, $post, [0.25, -0.5, 1.0]);
    ($this->put)($space->id, $post, [0.5, 0.5, 0.0]);

    expect($this->store->vectorOf($space->id, $post->id))->toBe([0.5, 0.5, 0.0])
        ->and($this->store->textHash($space->id, $post->id))->toBe(hash('sha256', $post->id, true))
        ->and($this->store->countIn($space->id))->toBe(1)
        ->and(DB::table('content_embeddings')->count())->toBe(1);
});

it('refuses a vector of the wrong size, a number that isn’t finite, or a hash that isn’t 32 bytes', function (array $vector, string $hash, string $message): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat.');

    expect(fn () => $this->store->put($space->id, $post->id, 'en', 'post', $hash, (string) $post->published_revision_id, $vector))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'too short' => [[1.0, 0.0], str_repeat('a', 32), 'This space holds vectors of 3 numbers, and this one has 2.'],
    'not finite' => [[1.0, NAN, 0.0], str_repeat('a', 32), 'A vector holds finite numbers only.'],
    'short hash' => [[1.0, 0.0, 0.0], 'abc', 'A text hash is the 32 bytes of a SHA-256.'],
]);

it('forgets an item in every space, and loses its rows when the item is deleted', function (): void {
    $one = $this->store->openSpace('openai', 'a', 3, 1);
    $this->store->setState($one->id, SpaceState::Active);
    $two = $this->store->openSpace('openai', 'b', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat.');
    $other = searchPublished($this->author, 'Quay', 'The quay.');

    foreach ([$one, $two] as $space) {
        ($this->put)($space->id, $post, [1.0, 0.0, 0.0]);
        ($this->put)($space->id, $other, [0.0, 1.0, 0.0]);
    }

    $this->store->forget($post->id);

    expect(DB::table('content_embeddings')->pluck('content_id')->unique()->values()->all())->toBe([$other->id]);

    DB::table('contents')->where('id', $other->id)->delete();

    expect(DB::table('content_embeddings')->count())->toBe(0);
});

it('finds the nearest items the site shows, in one language, closest first, with the request’s types, exclusions, limit and lowest similarity', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $near = searchPublished($this->author, 'Near', 'one');
    $nearer = searchPublished($this->author, 'Nearer', 'two');
    $far = searchPublished($this->author, 'Far', 'three');
    $page = searchPublished($this->author, 'Page', 'four', type: 'page');
    $french = searchPublished($this->author, 'Français', 'cinq');
    $trashed = searchPublished($this->author, 'Trashed', 'six');
    $draft = searchDraft($this->author, 'Draft', 'seven');
    $ahead = searchPublished($this->author, 'Ahead', 'eight');

    ($this->put)($space->id, $near, Pgvector::along(0, lean: 0.5));
    ($this->put)($space->id, $nearer, Pgvector::along(0, lean: 0.1));
    ($this->put)($space->id, $far, Pgvector::along(1));
    ($this->put)($space->id, $page, Pgvector::along(0, lean: 0.2));
    ($this->put)($space->id, $french, Pgvector::along(0), 'fr');
    ($this->put)($space->id, $trashed, Pgvector::along(0));
    ($this->put)($space->id, $ahead, Pgvector::along(0));
    $this->store->put($space->id, $draft->id, 'en', 'post', str_repeat('d', 32), (string) $draft->working_revision_id, Pgvector::along(0));
    pageTrash($trashed, $this->author);
    DB::table('contents')->where('id', $ahead->id)->update(['published_at' => now()->addDay()]);

    $query = Pgvector::along(0);
    $all = $this->store->nearestToVector($space->id, $query, 'en', new NearRequest);

    expect(($this->ids)($all))->toBe([$nearer->id, $page->id, $near->id, $far->id])
        ->and($all[0]->similarity)->toBeGreaterThan($all[1]->similarity)
        ->and($all[0]->stale)->toBeFalse()
        ->and($all[3]->similarity)->toEqualWithDelta(0.0, 0.001)
        ->and(($this->ids)($this->store->nearestToVector($space->id, $query, 'en', new NearRequest(types: ['post']))))->toBe([$nearer->id, $near->id, $far->id])
        ->and(($this->ids)($this->store->nearestToVector($space->id, $query, 'en', new NearRequest(excludeIds: [$nearer->id]))))->toBe([$page->id, $near->id, $far->id])
        ->and(($this->ids)($this->store->nearestToVector($space->id, $query, 'en', new NearRequest(limit: 2))))->toBe([$nearer->id, $page->id])
        ->and(($this->ids)($this->store->nearestToVector($space->id, $query, 'en', new NearRequest(minSimilarity: 0.5))))->toBe([$nearer->id, $page->id, $near->id])
        ->and(($this->ids)($this->store->nearestToVector($space->id, $query, 'fr', new NearRequest)))->toBe([$french->id])
        ->and($this->store->nearestToVector($space->id, $query, 'en', new NearRequest(types: [])))->toBe([]);
});

it('says a hit is stale when its vector was made from an older revision than the one published now', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat.');
    $this->store->put($space->id, $post->id, 'en', 'post', str_repeat('h', 32), '01ARZ3NDEKTSV4RRFFQ69G5FAV', Pgvector::along(0));

    expect($this->store->nearestToVector($space->id, Pgvector::along(0), 'en', new NearRequest)[0]->stale)->toBeTrue();
});

it('scores a pool of candidates exactly, closest first, leaving out those with no vector or that the site doesn’t show', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $a = searchPublished($this->author, 'A', 'a');
    $b = searchPublished($this->author, 'B', 'b');
    $none = searchPublished($this->author, 'None', 'none');
    $gone = searchPublished($this->author, 'Gone', 'gone');
    ($this->put)($space->id, $a, Pgvector::along(1));
    ($this->put)($space->id, $b, Pgvector::along(0, lean: 0.3));
    ($this->put)($space->id, $gone, Pgvector::along(0));
    pageTrash($gone, $this->author);

    $hits = $this->store->similarityTo($space->id, Pgvector::along(0), [$a->id, $b->id, $none->id, $gone->id, $b->id]);

    expect(($this->ids)($hits))->toBe([$b->id, $a->id])
        ->and($hits[0]->similarity)->toEqualWithDelta(1 / sqrt(1.09), 0.001)
        ->and($this->store->similarityTo($space->id, Pgvector::along(0), []))->toBe([]);
});

it('reads each space through its own index, cast to its own dimensions', function (): void {
    $small = $this->store->openSpace('openai', 'small', 3, 1);
    $this->store->setState($small->id, SpaceState::Active);
    $large = $this->store->openSpace('openai', 'large', 5, 1);

    foreach (range(1, 30) as $n) {
        $post = searchPublished($this->author, "Item {$n}", "body {$n}");
        ($this->put)($small->id, $post, Pgvector::along($n, 3, 0.1 * ($n % 7)));
        ($this->put)($large->id, $post, Pgvector::along($n, 5, 0.1 * ($n % 5)));
    }

    planFromCleanState('content_embeddings');
    planFromCleanState('contents');
    $plan = function (int $spaceId, array $vector): string {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->store->nearestToVector($spaceId, $vector, 'en', new NearRequest(limit: 5));
        $entry = collect(DB::getQueryLog())->first(fn (array $entry): bool => str_contains($entry['query'], 'WITH nearest'));
        DB::disableQueryLog();

        return DB::transaction(function () use ($entry): string {
            // A tiny table is cheaper to sort: with sorting off, only an index that matches the cast and the space can give the order.
            DB::statement('SET LOCAL enable_seqscan = off');
            DB::statement('SET LOCAL enable_sort = off');

            return collect(DB::select('EXPLAIN '.$entry['query'], $entry['bindings']))->pluck('QUERY PLAN')->implode("\n");
        });
    };

    expect($plan($small->id, Pgvector::along(0)))->toContain(SyncSpaceIndex::indexName($small->id))
        ->not->toContain(SyncSpaceIndex::indexName($large->id))
        ->and($plan($large->id, Pgvector::along(0, 5)))->toContain(SyncSpaceIndex::indexName($large->id))
        ->not->toContain(SyncSpaceIndex::indexName($small->id));
});

it('drops a space, its rows and its index', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat.');
    ($this->put)($space->id, $post, Pgvector::along(0));

    $this->store->dropSpace($space->id);

    expect($this->store->space($space->id))->toBeNull()
        ->and(DB::table('content_embeddings')->count())->toBe(0)
        ->and(DB::selectOne('SELECT to_regclass(?) IS NULL AS gone', [SyncSpaceIndex::indexName($space->id)])->gone)->toBeTrue();
});

it('builds an index again that a failed build left invalid', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    DB::statement('UPDATE pg_index SET indisvalid = false WHERE indexrelid = to_regclass(?)', [SyncSpaceIndex::indexName($space->id)]);

    expect(SyncSpaceIndex::isBuilt($space->id))->toBeFalse();

    (new SyncSpaceIndex($space->id))->handle();

    expect(SyncSpaceIndex::isBuilt($space->id))->toBeTrue();
});

it('reads past a long exclusion list without asking pgvector for more than it allows', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $post = searchPublished($this->author, 'Harbour', 'The lifeboat.');
    ($this->put)($space->id, $post, Pgvector::along(0));
    $excluded = array_map(fn (int $n): string => sprintf('01KEXCLUDED%015d', $n), range(1, NearRequest::MOST_EXCLUDED));

    $hits = $this->store->nearestToVector($space->id, Pgvector::along(0), 'en', new NearRequest(limit: 50, excludeIds: $excluded));

    expect(($this->ids)($hits))->toBe([$post->id]);
});

it('queues one index job per space at a time, however often it is asked', function (): void {
    Queue::fake();

    SyncSpaceIndex::dispatch(7);
    SyncSpaceIndex::dispatch(7);
    SyncSpaceIndex::dispatch(8);

    Queue::assertPushed(SyncSpaceIndex::class, 2);
});

it('leaves a space’s index alone while another worker is building it', function (): void {
    $space = $this->store->openSpace('openai', 'text-embedding-3-small', 3, 1);
    $name = SyncSpaceIndex::indexName($space->id);
    // Mid-build, a concurrent build's index is not valid yet.
    DB::statement('UPDATE pg_index SET indisvalid = false WHERE indexrelid = to_regclass(?)', [$name]);
    $oid = DB::selectOne('SELECT to_regclass(?)::oid AS oid', [$name])->oid;
    $other = DB::connectUsing('meaning_other_worker', [...DB::connection()->getConfig(), 'name' => 'meaning_other_worker']);
    $other->select('SELECT pg_advisory_lock(hashtext(?), ?)', [SyncSpaceIndex::LOCK, $space->id]);

    try {
        (new SyncSpaceIndex($space->id))->handle();
    } finally {
        $other->select('SELECT pg_advisory_unlock_all()');
        DB::purge('meaning_other_worker');
    }

    expect(DB::selectOne('SELECT to_regclass(?)::oid AS oid', [$name])->oid)->toBe($oid);
});
