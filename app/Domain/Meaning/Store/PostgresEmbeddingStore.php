<?php

/**
 * The vectors of search by meaning in PostgreSQL with pgvector (issue 948):
 * the spaces, one row per published item per space, and the nearest-neighbour
 * reads through each space's own partial HNSW index. Where pgvector or the
 * tables are missing it reads nothing and writes nothing, so a site without
 * them runs as before.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Store;

use App\Domain\Meaning\EmbeddingSpace;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Jobs\SyncSpaceIndex;
use App\Domain\Meaning\SpaceState;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearRequest;

final class PostgresEmbeddingStore implements EmbeddingStore
{
    /** The advisory lock ensure() and every change to a space take, by name. */
    public const string LOCK = 'teme.meaning.spaces';

    /** The most vectors an iterative scan visits before it gives up, as pgvector's own default. */
    public const int MOST_SCANNED = 20000;

    /** The largest candidate list pgvector takes for hnsw.ef_search, from its README. */
    public const int MOST_EF_SEARCH = 1000;

    /** What the site shows now, as public search has it: published, its time come, not trashed, public. */
    private const string LIVE = "c.status = 'published' AND c.published_at <= ? AND c.deleted_at IS NULL AND c.visibility = 'public' AND c.published_revision_id IS NOT NULL";

    /** Whether the extension and the tables were found, once found; never kept while missing. */
    private bool $found = false;

    public function available(): bool
    {
        if ($this->found) {
            return true;
        }

        $row = DB::selectOne(<<<'SQL'
            SELECT EXISTS (SELECT 1 FROM pg_catalog.pg_extension WHERE extname = ?)
                   AND to_regclass('public.embedding_spaces') IS NOT NULL
                   AND to_regclass('public.content_embeddings') IS NOT NULL AS present
            SQL, [MeaningTables::EXTENSION]);

        return $this->found = (bool) $row->present;
    }

    public function ensure(): void
    {
        if (! MeaningTables::extensionInstalled()) {
            return;
        }

        DB::transaction(function (): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK]);

            if (! MeaningTables::exist()) {
                MeaningTables::create();
            }
        });

        $this->found = false;

        // A space whose index a restore, a failed build or a missing worker left behind gets it built again.
        foreach (DB::select("SELECT id FROM embedding_spaces WHERE state <> 'retired' ORDER BY id") as $row) {
            if (! SyncSpaceIndex::isBuilt((int) $row->id)) {
                SyncSpaceIndex::dispatch((int) $row->id)->afterCommit();
            }
        }
    }

    public function activeSpace(): ?EmbeddingSpace
    {
        return $this->spaceWhere("state = 'active'");
    }

    public function buildingSpace(): ?EmbeddingSpace
    {
        return $this->spaceWhere("state = 'building'");
    }

    public function space(int $spaceId): ?EmbeddingSpace
    {
        return $this->spaceWhere('id = ?', [$spaceId]);
    }

    public function writableSpaces(): array
    {
        if (! $this->available()) {
            return [];
        }

        return array_map(self::spaceFrom(...), DB::select("SELECT * FROM embedding_spaces WHERE state IN ('active', 'building') ORDER BY state = 'building', id"));
    }

    /**
     * Returns the active space when it is already this model's; otherwise
     * makes this model's space the one being built, as a new space or by
     * reopening its retired one, whose rows are kept, and retires any other
     * being built, so at most one is. Its index is built after commit.
     *
     * @throws LogicException when pgvector or the tables are missing
     * @throws InvalidArgumentException for dimensions an index can't take
     */
    public function openSpace(string $provider, string $model, int $dimensions, int $recipe): EmbeddingSpace
    {
        $this->mustBeAvailable();

        if ($dimensions < 1 || $dimensions > MeaningTables::MOST_DIMENSIONS) {
            throw new InvalidArgumentException("An embedding space has 1 to 4,000 dimensions, not {$dimensions}.");
        }

        $id = DB::transaction(function () use ($provider, $model, $dimensions, $recipe): int {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK]);

            $same = DB::selectOne(
                'SELECT id, state FROM embedding_spaces WHERE provider = ? AND model = ? AND dimensions = ? AND recipe = ? FOR UPDATE',
                [$provider, $model, $dimensions, $recipe],
            );

            if ($same !== null && in_array($same->state, [SpaceState::Active->value, SpaceState::Building->value], true)) {
                return (int) $same->id;
            }

            DB::update("UPDATE embedding_spaces SET state = 'retired', retired_at = now(), updated_at = now() WHERE state = 'building'");

            if ($same !== null) {
                DB::update("UPDATE embedding_spaces SET state = 'building', retired_at = NULL, updated_at = now() WHERE id = ?", [$same->id]);

                return (int) $same->id;
            }

            return (int) DB::selectOne(
                "INSERT INTO embedding_spaces (provider, model, dimensions, recipe, state, created_at, updated_at) VALUES (?, ?, ?, ?, 'building', now(), now()) RETURNING id",
                [$provider, $model, $dimensions, $recipe],
            )->id;
        });

        SyncSpaceIndex::dispatch($id)->afterCommit();

        return $this->space($id) ?? throw new LogicException("Embedding space {$id} has gone.");
    }

    public function setState(int $spaceId, SpaceState $state): void
    {
        if (! $this->available()) {
            return;
        }

        DB::transaction(function () use ($spaceId, $state): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK]);

            // The one in that state before gives way: retired, and stamped for its clean-up.
            if ($state !== SpaceState::Retired) {
                DB::update("UPDATE embedding_spaces SET state = 'retired', retired_at = now(), updated_at = now() WHERE state = ? AND id <> ?", [$state->value, $spaceId]);
            }

            DB::update($state === SpaceState::Retired
                ? 'UPDATE embedding_spaces SET state = ?, retired_at = COALESCE(retired_at, now()), updated_at = now() WHERE id = ?'
                : 'UPDATE embedding_spaces SET state = ?, retired_at = NULL, updated_at = now() WHERE id = ?', [$state->value, $spaceId]);
        });
    }

    public function setProgress(int $spaceId, int $itemsDone, int $itemsWanted): void
    {
        if (! $this->available()) {
            return;
        }

        DB::update('UPDATE embedding_spaces SET items_done = ?, items_wanted = ?, updated_at = now() WHERE id = ?', [max(0, $itemsDone), max(0, $itemsWanted), $spaceId]);
    }

    /**
     * Deletes the space and its rows now; its index is dropped after commit
     * by SyncSpaceIndex, concurrently, so no read waits on the drop.
     */
    public function dropSpace(int $spaceId): void
    {
        if (! $this->available()) {
            return;
        }

        DB::transaction(function () use ($spaceId): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK]);
            DB::delete('DELETE FROM content_embeddings WHERE space_id = ?', [$spaceId]);
            DB::delete('DELETE FROM embedding_spaces WHERE id = ?', [$spaceId]);
        });

        SyncSpaceIndex::dispatch($spaceId)->afterCommit();
    }

    /**
     * @throws InvalidArgumentException when the space doesn't exist, or the hash or the vector has the wrong size
     */
    public function put(int $spaceId, string $contentId, string $language, string $type, string $textHash, string $revisionId, array $vector): void
    {
        if (! $this->available()) {
            return;
        }

        if (strlen($textHash) !== 32) {
            throw new InvalidArgumentException('A text hash is the 32 bytes of a SHA-256.');
        }

        $space = $this->space($spaceId) ?? throw new InvalidArgumentException("There is no embedding space {$spaceId}.");

        DB::insert(<<<'SQL'
            INSERT INTO content_embeddings (space_id, content_id, language, type, text_hash, revision_id, embedding, embedded_at)
            VALUES (?, ?, ?, ?, decode(?, 'hex'), ?, CAST(? AS halfvec), now())
            ON CONFLICT (space_id, content_id) DO UPDATE
               SET language = EXCLUDED.language,
                   type = EXCLUDED.type,
                   text_hash = EXCLUDED.text_hash,
                   revision_id = EXCLUDED.revision_id,
                   embedding = EXCLUDED.embedding,
                   embedded_at = EXCLUDED.embedded_at
            SQL, [$spaceId, $contentId, $language, $type, bin2hex($textHash), $revisionId, self::literal($vector, $space->dimensions)]);
    }

    public function textHash(int $spaceId, string $contentId): ?string
    {
        if (! $this->available()) {
            return null;
        }

        $row = DB::selectOne("SELECT encode(text_hash, 'hex') AS hash FROM content_embeddings WHERE space_id = ? AND content_id = ?", [$spaceId, $contentId]);

        if ($row === null) {
            return null;
        }

        $hash = hex2bin((string) $row->hash);

        return $hash === false ? null : $hash;
    }

    public function forget(string $contentId): void
    {
        if (! $this->available()) {
            return;
        }

        DB::delete('DELETE FROM content_embeddings WHERE content_id = ?', [$contentId]);
    }

    public function vectorOf(int $spaceId, string $contentId): ?array
    {
        if (! $this->available()) {
            return null;
        }

        $row = DB::selectOne('SELECT CAST(embedding AS text) AS embedding FROM content_embeddings WHERE space_id = ? AND content_id = ?', [$spaceId, $contentId]);

        return $row === null ? null : self::vectorFrom((string) $row->embedding);
    }

    /**
     * Reads through the space's own index, cast to its dimensions as the
     * index is, with an iterative scan so filters never leave a short page.
     * Leaves out items the site doesn't show now, those of other languages
     * or types, and those the request excludes.
     *
     * @throws InvalidArgumentException when the vector's size isn't the space's
     */
    public function nearestToVector(int $spaceId, array $vector, string $language, NearRequest $request): array
    {
        if (! $this->available()) {
            return [];
        }

        $space = $this->space($spaceId);

        if ($space === null) {
            return [];
        }

        $dimensions = $space->dimensions;
        $literal = self::literal($vector, $dimensions);
        $filters = '';
        $bindings = [$literal, $language, self::now()];

        if ($request->types !== null) {
            if ($request->types === []) {
                return [];
            }

            $filters .= ' AND e.type IN ('.self::marks($request->types).')';
            array_push($bindings, ...$request->types);
        }

        if ($request->excludeIds !== []) {
            $filters .= ' AND e.content_id NOT IN ('.self::marks($request->excludeIds).')';
            array_push($bindings, ...$request->excludeIds);
        }

        $bindings[] = $literal;
        $bindings[] = $request->limit;
        $closest = '';

        if ($request->minSimilarity !== null) {
            $closest = 'WHERE nearest.distance <= ?';
            $bindings[] = 1.0 - $request->minSimilarity;
        }

        // Written out, never bound: the planner matches the index's expression and predicate only to constants.
        $cast = "CAST(e.embedding AS halfvec({$dimensions}))";
        $query = "CAST(? AS halfvec({$dimensions}))";
        $live = self::LIVE;

        // pgvector's README: filters inside a materialized CTE, the distance's outside, then strict order.
        $sql = <<<SQL
            WITH nearest AS MATERIALIZED (
                SELECT e.content_id, {$cast} <=> {$query} AS distance, e.revision_id <> c.published_revision_id AS stale
                  FROM content_embeddings AS e
                  JOIN contents AS c ON c.id = e.content_id
                 WHERE e.space_id = {$space->id}
                   AND e.language = ?
                   AND {$live}{$filters}
                 ORDER BY {$cast} <=> {$query}
                 LIMIT ?
            )
            SELECT content_id, distance, stale FROM nearest {$closest} ORDER BY distance + 0, content_id
            SQL;

        $rows = DB::transaction(function () use ($sql, $bindings, $request): array {
            DB::statement("SET LOCAL hnsw.iterative_scan = 'relaxed_order'");
            DB::statement('SET LOCAL hnsw.ef_search = '.min(self::MOST_EF_SEARCH, max(40, 2 * ($request->limit + count($request->excludeIds)))));
            DB::statement('SET LOCAL hnsw.max_scan_tuples = '.self::MOST_SCANNED);

            return DB::select($sql, $bindings);
        });

        return array_map(self::hitFrom(...), $rows);
    }

    /**
     * Compares each candidate exactly, with no index: there are at most a few
     * hundred. Only items the site shows now are returned.
     *
     * @throws InvalidArgumentException when the vector's size isn't the space's
     */
    public function similarityTo(int $spaceId, array $vector, array $candidateIds): array
    {
        if ($candidateIds === [] || ! $this->available()) {
            return [];
        }

        $space = $this->space($spaceId);

        if ($space === null) {
            return [];
        }

        $candidates = array_values(array_unique($candidateIds));
        $marks = self::marks($candidates);
        $live = self::LIVE;

        $rows = DB::select(<<<SQL
            SELECT e.content_id, e.embedding <=> CAST(? AS halfvec) AS distance, e.revision_id <> c.published_revision_id AS stale
              FROM content_embeddings AS e
              JOIN contents AS c ON c.id = e.content_id
             WHERE e.space_id = ?
               AND e.content_id IN ({$marks})
               AND {$live}
             ORDER BY distance, e.content_id
            SQL, [self::literal($vector, $space->dimensions), $spaceId, ...$candidates, self::now()]);

        return array_map(self::hitFrom(...), $rows);
    }

    public function countIn(int $spaceId): int
    {
        if (! $this->available()) {
            return 0;
        }

        $live = self::LIVE;

        return (int) DB::selectOne(<<<SQL
            SELECT count(*) AS n
              FROM content_embeddings AS e
              JOIN contents AS c ON c.id = e.content_id
             WHERE e.space_id = ?
               AND {$live}
            SQL, [$spaceId, self::now()])->n;
    }

    /**
     * Returns the ids of the spaces retired before $before, lowest first:
     * those the daily sweep drops. None without pgvector or the tables.
     *
     * @return list<int>
     */
    public function retiredBefore(DateTimeInterface $before): array
    {
        if (! $this->available()) {
            return [];
        }

        $rows = DB::select(
            "SELECT id FROM embedding_spaces WHERE state = 'retired' AND retired_at < ? ORDER BY id",
            [$before->format(DateTimeInterface::ATOM)],
        );

        return array_map(fn (object $row): int => (int) $row->id, $rows);
    }

    /**
     * Returns a vector as pgvector's text form, refusing one of the wrong size
     * or with a number that isn't finite.
     *
     * @param  array<array-key, mixed>  $vector
     *
     * @throws InvalidArgumentException
     */
    public static function literal(array $vector, int $dimensions): string
    {
        if (count($vector) !== $dimensions) {
            throw new InvalidArgumentException(sprintf('This space holds vectors of %d numbers, and this one has %d.', $dimensions, count($vector)));
        }

        $numbers = [];

        foreach ($vector as $number) {
            if (! is_int($number) && ! is_float($number) || ! is_finite((float) $number)) {
                throw new InvalidArgumentException('A vector holds finite numbers only.');
            }

            $numbers[] = (float) $number;
        }

        return json_encode($numbers, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Returns pgvector's text form as numbers.
     *
     * @return list<float>
     */
    public static function vectorFrom(string $text): array
    {
        $numbers = json_decode($text, true, flags: JSON_THROW_ON_ERROR);

        return is_array($numbers) ? array_values(array_map(floatval(...), $numbers)) : [];
    }

    /**
     * The moment an item's time must have come by, as PHP's clock has it, as public search binds it.
     */
    private static function now(): string
    {
        return now()->toIso8601String();
    }

    /**
     * @param  list<mixed>  $bindings
     */
    private function spaceWhere(string $condition, array $bindings = []): ?EmbeddingSpace
    {
        if (! $this->available()) {
            return null;
        }

        $row = DB::selectOne("SELECT * FROM embedding_spaces WHERE {$condition} ORDER BY id LIMIT 1", $bindings);

        return $row === null ? null : self::spaceFrom($row);
    }

    private static function spaceFrom(object $row): EmbeddingSpace
    {
        return new EmbeddingSpace(
            (int) $row->id,
            (string) $row->provider,
            (string) $row->model,
            (int) $row->dimensions,
            (int) $row->recipe,
            SpaceState::from((string) $row->state),
            (int) $row->items_done,
            (int) $row->items_wanted,
        );
    }

    private static function hitFrom(object $row): NearHit
    {
        // Cosine distance is 1 less the similarity; halfvec's rounding can carry it a hair past the ends.
        return new NearHit((string) $row->content_id, max(-1.0, min(1.0, 1.0 - (float) $row->distance)), (bool) $row->stale);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * @throws LogicException
     */
    private function mustBeAvailable(): void
    {
        if (! $this->available()) {
            throw new LogicException('Search by meaning needs pgvector and its tables, and this database has neither.');
        }
    }
}
