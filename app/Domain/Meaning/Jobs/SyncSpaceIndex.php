<?php

/**
 * Keeps one embedding space's HNSW index as the space is (issue 948): built,
 * concurrently, on the vector cast to the space's dimensions and only over
 * its rows, while the space is building or active; dropped, concurrently,
 * once the space has gone. Never inside a transaction, as PostgreSQL asks of
 * CONCURRENTLY, and never in a migration. One job per space is queued at a
 * time, and one runs at a time, so a second never drops a build in progress.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Meaning\Store\MeaningTables;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\DB;

#[Connection('database-long')]
#[Queue('long')]
final class SyncSpaceIndex implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** A large site's index takes minutes to build; past the database connection's 90 seconds, so it runs on database-long. */
    public int $timeout = 1800;

    /** How long a queued job keeps others for its space out, in seconds: past its timeout and its retries. */
    public int $uniqueFor = 7200;

    /** The advisory lock a running job holds for its space, by name and the space's id. */
    public const string LOCK = 'teme.meaning.index';

    public function __construct(public readonly int $spaceId) {}

    /**
     * Returns the space, so one job per space is queued at a time.
     */
    public function uniqueId(): string
    {
        return (string) $this->spaceId;
    }

    /**
     * Returns the index's name for a space.
     */
    public static function indexName(int $spaceId): string
    {
        return "content_embeddings_space_{$spaceId}";
    }

    /**
     * Returns whether a space's index exists and is valid: a concurrent build
     * that failed leaves an invalid one behind, which reads can't use.
     */
    public static function isBuilt(int $spaceId): bool
    {
        return (bool) DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM pg_catalog.pg_index AS i
                JOIN pg_catalog.pg_class AS c ON c.oid = i.indexrelid
                JOIN pg_catalog.pg_namespace AS n ON n.oid = c.relnamespace
                WHERE n.nspname = 'public' AND c.relname = ? AND i.indisvalid
            ) AS built
            SQL, [self::indexName($spaceId)])->built;
    }

    public function handle(): void
    {
        if (! MeaningTables::extensionInstalled() || ! MeaningTables::exist()) {
            return;
        }

        // Another worker building this space's index holds this; its index is invalid until done, and is left alone.
        if (! (bool) DB::selectOne('SELECT pg_try_advisory_lock(hashtext(?), ?) AS taken', [self::LOCK, $this->spaceId])->taken) {
            return;
        }

        try {
            $this->sync();
        } finally {
            DB::select('SELECT pg_advisory_unlock(hashtext(?), ?)', [self::LOCK, $this->spaceId]);
        }
    }

    private function sync(): void
    {
        $name = self::indexName($this->spaceId);
        // A queue worker runs outside any transaction; run inline inside one, as the sync queue does, it can't build concurrently.
        $concurrently = DB::transactionLevel() === 0 ? ' CONCURRENTLY' : '';
        $space = DB::selectOne("SELECT dimensions FROM embedding_spaces WHERE id = ? AND state <> 'retired'", [$this->spaceId]);

        if ($this->gone()) {
            DB::statement("DROP INDEX{$concurrently} IF EXISTS {$name}");

            return;
        }

        // A retired space keeps its index until it is dropped, for the days it may be opened again.
        if ($space === null || self::isBuilt($this->spaceId)) {
            return;
        }

        // What a failed build left: invalid, so it is dropped and built again.
        DB::statement("DROP INDEX{$concurrently} IF EXISTS {$name}");

        $dimensions = (int) $space->dimensions;

        // The cast and the predicate are the ones PostgresEmbeddingStore reads with, so the planner matches them.
        DB::statement("CREATE INDEX{$concurrently} {$name} ON content_embeddings USING hnsw ((CAST(embedding AS halfvec({$dimensions}))) halfvec_cosine_ops) WHERE space_id = {$this->spaceId}");

        // The space dropped while this was building: its drop was kept out by this job, so it falls to it.
        if ($this->gone()) {
            DB::statement("DROP INDEX{$concurrently} IF EXISTS {$name}");
        }
    }

    /**
     * Returns whether the space has been dropped, asking the database each time.
     *
     * @phpstan-impure
     */
    private function gone(): bool
    {
        return DB::selectOne('SELECT 1 AS here FROM embedding_spaces WHERE id = ?', [$this->spaceId]) === null;
    }
}
