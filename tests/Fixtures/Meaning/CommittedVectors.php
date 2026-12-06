<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use App\Domain\Meaning\Jobs\SyncSpaceIndex;
use App\Domain\Meaning\Store\MeaningTables;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * pgvector, its tables, one item's vector and its space's index, committed through a session of
 * their own, so a backup's pg_dump sees them as it sees a site's (issue 948).
 * delete() in afterEach takes all of it away again, leaving the test database
 * as the migrations made it.
 */
final class CommittedVectors
{
    private const string NAME = 'meaning_committed';

    private function __construct(public readonly string $contentId, public readonly int $spaceId) {}

    public static function make(): self
    {
        $session = self::session();
        $contentId = '01KCOMM1TTEDVECT0RS0000000';

        $spaceId = $session->transaction(function () use ($session, $contentId): int {
            $session->statement('CREATE EXTENSION IF NOT EXISTS vector');
            MeaningTables::create($session);
            $session->table('contents')->insert(['id' => $contentId, 'type' => 'post', 'slug' => 'committed-vectors', 'status' => 'published']);
            $spaceId = (int) $session->selectOne("INSERT INTO embedding_spaces (provider, model, dimensions, recipe, state) VALUES ('openai', 'text-embedding-3-small', 3, 1, 'active') RETURNING id")->id;
            $session->insert("INSERT INTO content_embeddings (space_id, content_id, language, type, text_hash, revision_id, embedding, embedded_at) VALUES (?, ?, 'en', 'post', decode(repeat('ab', 32), 'hex'), ?, '[0.5,0.25,1]', now())", [$spaceId, $contentId, $contentId]);
            $name = SyncSpaceIndex::indexName($spaceId);
            $session->statement("CREATE INDEX {$name} ON content_embeddings USING hnsw ((CAST(embedding AS halfvec(3))) halfvec_cosine_ops) WHERE space_id = {$spaceId}");

            return $spaceId;
        });

        return new self($contentId, $spaceId);
    }

    public function delete(): void
    {
        $session = self::session();
        $session->statement('DROP TABLE IF EXISTS content_embeddings');
        $session->statement('DROP TABLE IF EXISTS embedding_spaces');
        $session->statement('DROP EXTENSION IF EXISTS vector');
        $session->table('contents')->where('id', $this->contentId)->delete();
        DB::purge(self::NAME);
    }

    private static function session(): ConnectionInterface
    {
        if (! array_key_exists(self::NAME, DB::getConnections())) {
            /** @var array<string, mixed> $config */
            $config = DB::connection()->getConfig();

            DB::connectUsing(self::NAME, [...$config, 'name' => self::NAME]);
        }

        return DB::connection(self::NAME);
    }
}
