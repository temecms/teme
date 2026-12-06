<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Checks\Pgvector as PgvectorCheck;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Jobs\SyncSpaceIndex;
use App\Domain\Meaning\SpaceState;
use App\Domain\Meaning\Store\MeaningTables;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Meaning\NearRequest;

uses(RefreshDatabase::class);

// The migrations ran without pgvector here, as on every site that hasn't it (issue 948).
beforeEach(function (): void {
    expect(MeaningTables::extensionInstalled())->toBeFalse('These tests run on a database without pgvector.');
    $this->store = app(EmbeddingStore::class);
});

it('migrates without making the tables, and says the store isn’t available', function (): void {
    expect(MeaningTables::exist())->toBeFalse()
        ->and($this->store->available())->toBeFalse();
});

it('makes nothing when asked to make the tables, and reads and writes nothing, never failing', function (): void {
    $this->store->ensure();

    $this->store->forget('01ARZ3NDEKTSV4RRFFQ69G5FAV');
    $this->store->put(1, '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'en', 'post', str_repeat('a', 32), '01ARZ3NDEKTSV4RRFFQ69G5FAV', [1.0]);
    $this->store->setState(1, SpaceState::Active);
    $this->store->setProgress(1, 1, 1);
    $this->store->dropSpace(1);

    expect(MeaningTables::exist())->toBeFalse()
        ->and($this->store->activeSpace())->toBeNull()
        ->and($this->store->buildingSpace())->toBeNull()
        ->and($this->store->writableSpaces())->toBe([])
        ->and($this->store->textHash(1, '01ARZ3NDEKTSV4RRFFQ69G5FAV'))->toBeNull()
        ->and($this->store->vectorOf(1, '01ARZ3NDEKTSV4RRFFQ69G5FAV'))->toBeNull()
        ->and($this->store->nearestToVector(1, [1.0], 'en', new NearRequest))->toBe([])
        ->and($this->store->similarityTo(1, [1.0], ['01ARZ3NDEKTSV4RRFFQ69G5FAV']))->toBe([])
        ->and($this->store->countIn(1))->toBe(0)
        ->and($this->store->retiredBefore(now()))->toBe([])
        ->and(fn () => $this->store->openSpace('openai', 'text-embedding-3-small', 1536, 1))
        ->toThrow(LogicException::class, 'Search by meaning needs pgvector and its tables, and this database has neither.');
});

it('publishes an item and shows its page as before, queueing nothing for an index', function (): void {
    Queue::fake();
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $author = User::factory()->create()->assignRole('editor');

    $post = searchPublished($author, 'Harbour notes', 'The lifeboat crew launched at dawn.');

    expect($post->status)->toBe('published');
    addrGet('/'.$post->slug.'/')->assertOk()->assertSee('The lifeboat crew launched at dawn.');
    Queue::assertNotPushed(SyncSpaceIndex::class);
});

it('says in the doctor that search by meaning stays off, and how to switch it on', function (): void {
    $findings = app(PgvectorCheck::class)->examine();

    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity)->toBe(Severity::Info)
        ->and($findings[0]->message)->toBeIn([
            "pgvector isn't installed in Teme's database, so search by meaning stays off.",
            "This PostgreSQL server doesn't have pgvector, so search by meaning stays off.",
        ])
        ->and($findings[0]->fix)->toContain('docs/guides/operators/database.md');

    // The run on plain PostgreSQL has no pgvector to offer at all.
    if ((bool) getenv('TEME_FORBID_PGVECTOR')) {
        expect($findings[0]->message)->toBe("This PostgreSQL server doesn't have pgvector, so search by meaning stays off.");
    }
});

it('says, preparing, that there is nothing to prepare without pgvector, and fails', function (): void {
    $this->artisan('teme:embeddings:prepare')
        ->expectsOutputToContain('pgvector isn\'t installed in this database, so there is nothing to prepare.')
        ->assertFailed();

    expect(MeaningTables::exist())->toBeFalse();
});
