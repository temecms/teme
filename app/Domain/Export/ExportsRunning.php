<?php

/**
 * Says an export is running while it runs: a shared PostgreSQL advisory lock
 * the export takes in its own transaction, let go when that transaction
 * ends, and counted from pg_locks by the Update screen (issue 796).
 *
 * @package Teme
 * @since   1.14.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final readonly class ExportsRunning
{
    /** The lock's name, which PostgreSQL's hashtext() turns into its key. */
    public const string KEY = 'teme.export';

    /**
     * Takes the lock in the connection's transaction, shared, so exports never wait on each other.
     */
    public static function hold(ConnectionInterface $connection): void
    {
        $connection->select('SELECT pg_advisory_xact_lock_shared(hashtext(?))', [self::KEY]);
    }

    /**
     * Returns how many sessions hold the lock now: one for each export running.
     */
    public function count(): int
    {
        // An eight-byte key is split in pg_locks: its high half is classid, its low half objid, and objsubid is 1.
        // The view lists every database's locks, and each Teme site on the server has this key (issue 1574).
        return (int) DB::scalar(<<<'SQL'
            SELECT count(DISTINCT pid)
            FROM pg_locks
            WHERE locktype = 'advisory'
              AND database = (SELECT oid FROM pg_database WHERE datname = current_database())
              AND granted
              AND objsubid = 1
              AND classid = ((hashtext(?)::bigint >> 32) & 4294967295)::oid
              AND objid = (hashtext(?)::bigint & 4294967295)::oid
            SQL, [self::KEY, self::KEY]);
    }
}
