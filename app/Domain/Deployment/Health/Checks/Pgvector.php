<?php

/**
 * Says whether pgvector, which search by meaning needs, is in the site's
 * database (issue 948), and, where it is, whether its tables are made and the
 * spare database has it too, without which the weekly test restore fails.
 * pgvector is optional, so its absence is only noted. It reads the catalog only.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health\Checks;

use App\Domain\Backups\Verify\SpareDatabase;
use App\Domain\Deployment\DatabaseAddress;
use App\Domain\Deployment\Health\DoctorCheck;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Meaning\Store\MeaningTables;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;

final readonly class Pgvector implements DoctorCheck
{
    /** Where the operators' guide says how to install it. */
    public const string GUIDE = 'docs/guides/operators/database.md';

    public function title(): string
    {
        return 'pgvector';
    }

    public function examine(): array
    {
        if (! MeaningTables::extensionInstalled()) {
            return MeaningTables::extensionOffered()
                ? [new Finding(Severity::Info, "pgvector isn't installed in Teme's database, so search by meaning stays off.", 'As a superuser, in the site\'s database and the spare one: CREATE EXTENSION IF NOT EXISTS vector; then run php artisan teme:embeddings:prepare. '.self::GUIDE.' says more.')]
                : [new Finding(Severity::Info, "This PostgreSQL server doesn't have pgvector, so search by meaning stays off.", 'Run PostgreSQL 18 with pgvector, as the recipe\'s pgvector/pgvector image does. '.self::GUIDE.' says more.')];
        }

        $version = (string) DB::selectOne('SELECT extversion FROM pg_catalog.pg_extension WHERE extname = ?', [MeaningTables::EXTENSION])->extversion;

        if (! MeaningTables::exist()) {
            return [new Finding(Severity::Warning, "pgvector {$version} is installed, but the tables search by meaning keeps aren't made yet.", 'Run php artisan teme:embeddings:prepare.')];
        }

        $findings = [new Finding(Severity::Ok, "pgvector {$version} is installed, and search by meaning can be switched on.")];

        // The temporary database is made from template0 by an account that can't install extensions.
        if (SpareDatabase::testRestoreUsesTemporary()) {
            $findings[] = new Finding(Severity::Warning, "The weekly test restore's temporary database can't have pgvector, so the test restore will fail.", 'Name a spare database that has pgvector as TEME_VERIFY_DATABASE. '.self::GUIDE.' says how.');

            return $findings;
        }

        $spare = $this->spareLacksIt();

        if ($spare !== null) {
            $findings[] = new Finding(Severity::Warning, "The spare database {$spare} doesn't have pgvector, so the weekly test restore will fail.", "As a superuser, connected to {$spare}: CREATE EXTENSION IF NOT EXISTS vector;");
        }

        return $findings;
    }

    /**
     * The named spare database's name when it is reachable and lacks the
     * extension; null otherwise, as TestRestoreDatabase speaks of the rest.
     */
    private function spareLacksIt(): ?string
    {
        if (SpareDatabase::testRestoreUsesTemporary() || ! SpareDatabase::isNamed() || DatabaseAddress::problemsOf(app('config'), SpareDatabase::CONNECTION) !== []) {
            return null;
        }

        try {
            $has = MeaningTables::extensionInstalled(DB::connection(SpareDatabase::CONNECTION));
        } catch (QueryException|PDOException) {
            return null;
        } finally {
            DB::purge(SpareDatabase::CONNECTION);
        }

        return $has ? null : (string) config('database.connections.'.SpareDatabase::CONNECTION.'.database');
    }
}
