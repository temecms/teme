<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Store\MeaningTables;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;

/**
 * pgvector for one test (issue 948): installed in the test's own transaction
 * by the test's role, which is a superuser here, and the tables made by the
 * store, so RefreshDatabase's rollback takes both away again. Where the server
 * hasn't pgvector the test is skipped, or fails where CI says it must have it
 * (TEME_REQUIRE_PGVECTOR) or must not (TEME_FORBID_PGVECTOR).
 */
final class Pgvector
{
    /**
     * Skips the test where the server hasn't pgvector to install, or fails
     * it where the run says the server must have it, or must not.
     */
    public static function offered(): void
    {
        $offered = MeaningTables::extensionOffered();

        if ((bool) getenv('TEME_FORBID_PGVECTOR')) {
            Assert::assertFalse($offered, 'This run must have no pgvector, and the server has it.');
            Assert::markTestSkipped('No pgvector on this server, as this run asks.');
        }

        if (! $offered) {
            if ((bool) getenv('TEME_REQUIRE_PGVECTOR')) {
                Assert::fail('This run needs pgvector, and the server has none.');
            }

            Assert::markTestSkipped('No pgvector on this server.');
        }
    }

    /**
     * @param  bool  $tables  whether the store makes its tables too, as a site that has run teme:embeddings:prepare
     */
    public static function install(bool $tables = true): void
    {
        self::offered();

        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        if ($tables) {
            app(EmbeddingStore::class)->ensure();
        }
    }

    /**
     * A vector of $dimensions numbers pointing mostly along $axis, with $lean
     * of it along the next axis, so tests can say which is nearer.
     *
     * @return list<float>
     */
    public static function along(int $axis, int $dimensions = 3, float $lean = 0.0): array
    {
        $vector = array_fill(0, $dimensions, 0.0);
        $vector[$axis % $dimensions] = 1.0;
        $vector[($axis + 1) % $dimensions] += $lean;

        return $vector;
    }
}
