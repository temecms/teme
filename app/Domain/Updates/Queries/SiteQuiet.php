<?php

/**
 * What is in flight that a deploy would cut short: a backup, an export, or the jobs the workers have in hand, each
 * read from Teme's own database (I-3336).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Backups\BackupLock;
use App\Domain\Export\ExportsRunning;
use Illuminate\Support\Facades\DB;

final readonly class SiteQuiet
{
    /** A backup holds the backup lock. */
    public const string BACKUP = 'backup';

    /** An export of the site is being made. */
    public const string EXPORT = 'export';

    /** A worker has a job in hand, on the default or the long queue. */
    public const string JOBS = 'jobs';

    public function __construct(private BackupLock $backups, private ExportsRunning $exports) {}

    /**
     * What an update waits for now, the longest first, with how many; null when nothing is in flight.
     *
     * @return array{what: self::BACKUP|self::EXPORT|self::JOBS, count: int}|null
     */
    public function inFlight(): ?array
    {
        if ($this->backups->isHeld()) {
            return ['what' => self::BACKUP, 'count' => 1];
        }

        $exports = $this->exports->count();

        if ($exports > 0) {
            return ['what' => self::EXPORT, 'count' => $exports];
        }

        $jobs = $this->jobs(taken: true);

        return $jobs > 0 ? ['what' => self::JOBS, 'count' => $jobs] : null;
    }

    /**
     * How many jobs are due that no worker has taken.
     */
    public function waiting(): int
    {
        return $this->jobs(taken: false);
    }

    private function jobs(bool $taken): int
    {
        $tables = [];

        foreach (['database', 'database-long'] as $queue) {
            $connection = config("queue.connections.{$queue}.connection");
            $connection = is_string($connection) ? $connection : null;
            $table = (string) config("queue.connections.{$queue}.table", 'jobs');
            // Both queues are usually one table, which is counted once.
            $tables["{$connection}\0{$table}"] = [$connection, $table];
        }

        $count = 0;

        foreach ($tables as [$connection, $table]) {
            $jobs = DB::connection($connection)->table($table);
            $count += $taken
                ? $jobs->whereNotNull('reserved_at')->count()
                : $jobs->whereNull('reserved_at')->where('available_at', '<=', now()->getTimestamp())->count();
        }

        return $count;
    }
}
