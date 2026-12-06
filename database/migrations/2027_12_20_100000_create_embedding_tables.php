<?php

/**
 * Migration: creates the tables search by meaning keeps (issue 948), only
 * where pgvector is installed. Elsewhere it does nothing, so every site runs
 * the same migrations, and EmbeddingStore::ensure() makes the tables the day
 * the extension appears.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Meaning\Store\MeaningTables;
use App\Domain\Meaning\Store\PostgresEmbeddingStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! MeaningTables::extensionInstalled()) {
            return;
        }

        // The lock EmbeddingStore::ensure() takes, so the two never make the tables at once.
        DB::transaction(function (): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [PostgresEmbeddingStore::LOCK]);

            if (! MeaningTables::exist()) {
                MeaningTables::create();
            }
        });
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS content_embeddings');
        DB::statement('DROP TABLE IF EXISTS embedding_spaces');
    }
};
