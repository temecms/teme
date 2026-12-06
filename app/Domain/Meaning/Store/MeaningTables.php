<?php

/**
 * The two tables search by meaning keeps (issue 948): the spaces, and one row
 * per published item per space with its vector as a halfvec of no fixed
 * dimension. Made only where pgvector is installed, by the migration or later
 * by EmbeddingStore::ensure(), so every site runs the same migrations.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Store;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class MeaningTables
{
    /** The extension's name, as pg_extension and CREATE EXTENSION know it. */
    public const string EXTENSION = 'vector';

    /** The most dimensions an HNSW index on a halfvec takes, from pgvector's README. */
    public const int MOST_DIMENSIONS = 4000;

    /**
     * Returns whether pgvector is installed in the database the connection reaches.
     */
    public static function extensionInstalled(?ConnectionInterface $connection = null): bool
    {
        return (bool) ($connection ?? DB::connection())->selectOne(
            'SELECT EXISTS (SELECT 1 FROM pg_catalog.pg_extension WHERE extname = ?) AS installed',
            [self::EXTENSION],
        )->installed;
    }

    /**
     * Returns whether the server could install pgvector: its files are there,
     * whether or not a superuser has installed it in this database.
     */
    public static function extensionOffered(?ConnectionInterface $connection = null): bool
    {
        return (bool) ($connection ?? DB::connection())->selectOne(
            'SELECT EXISTS (SELECT 1 FROM pg_catalog.pg_available_extensions WHERE name = ?) AS offered',
            [self::EXTENSION],
        )->offered;
    }

    /**
     * Returns whether both tables exist.
     */
    public static function exist(?ConnectionInterface $connection = null): bool
    {
        return (bool) ($connection ?? DB::connection())->selectOne(
            "SELECT to_regclass('public.embedding_spaces') IS NOT NULL AND to_regclass('public.content_embeddings') IS NOT NULL AS present",
        )->present;
    }

    /**
     * Makes both tables. The caller has checked that pgvector is installed and
     * that they don't exist yet, inside a transaction.
     */
    public static function create(?ConnectionInterface $connection = null): void
    {
        $connection ??= DB::connection();

        $connection->statement(<<<'SQL'
            CREATE TABLE embedding_spaces (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                provider varchar(64) NOT NULL,
                model varchar(255) NOT NULL,
                dimensions integer NOT NULL CHECK (dimensions BETWEEN 1 AND 4000),
                recipe integer NOT NULL CHECK (recipe >= 1),
                state varchar(16) NOT NULL CHECK (state IN ('building', 'active', 'retired')),
                items_done integer NOT NULL DEFAULT 0 CHECK (items_done >= 0),
                items_wanted integer NOT NULL DEFAULT 0 CHECK (items_wanted >= 0),
                retired_at timestamp(0) with time zone NULL,
                created_at timestamp(0) with time zone NULL,
                updated_at timestamp(0) with time zone NULL,
                CONSTRAINT embedding_spaces_model_unique UNIQUE (provider, model, dimensions, recipe)
            )
            SQL);

        // At most one space is read from, and at most one is built beside it.
        $connection->statement("CREATE UNIQUE INDEX embedding_spaces_one_active ON embedding_spaces ((true)) WHERE state = 'active'");
        $connection->statement("CREATE UNIQUE INDEX embedding_spaces_one_building ON embedding_spaces ((true)) WHERE state = 'building'");

        // A halfvec of no fixed dimension: each space's own partial index casts it to its size (SyncSpaceIndex).
        $connection->statement(<<<'SQL'
            CREATE TABLE content_embeddings (
                space_id bigint NOT NULL REFERENCES embedding_spaces (id) ON DELETE CASCADE,
                content_id char(26) NOT NULL REFERENCES contents (id) ON DELETE CASCADE,
                language varchar(35) NOT NULL,
                type varchar(64) NOT NULL,
                text_hash bytea NOT NULL CHECK (octet_length(text_hash) = 32),
                revision_id char(26) NOT NULL,
                embedding halfvec NOT NULL,
                embedded_at timestamp(0) with time zone NOT NULL,
                PRIMARY KEY (space_id, content_id)
            )
            SQL);

        // forget() and the cascade from contents find an item's rows in every space.
        $connection->statement('CREATE INDEX content_embeddings_content_id ON content_embeddings (content_id)');
    }
}
