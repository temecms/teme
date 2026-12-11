<?php

/**
 * Notices an address rebuild that has not moved for ten minutes with no part of
 * it queued, as when a worker was killed after Laravel took a part's unique lock
 * and before its job row was written, and queues the part its cursor names,
 * letting go of the stale lock first (issue 927). A part that runs twice
 * rebuilds and counts nothing the second time, so a part still waiting is
 * harmless. It acts for the rebuild shown on Settings › Addresses, only on a database queue (a lock on Redis
 * may be live), never on a rebuild whose part failed, and at most three times.
 *
 * @package Teme
 * @since   1.24.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Addresses\Operations;

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\UniqueLock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class ResumeStalledAddressRebuild extends BaseOperation
{
    /** Seconds a rebuild may sit still: far longer than a part takes, and than a busy queue's wait for one. */
    public const int STALLED_AFTER = 600;

    /** Times a rebuild is queued again before it is left for a new one: a part that keeps failing would loop forever. */
    public const int MOST_RESUMES = 3;

    protected function authorize(OperationInput $input): void
    {
        if (! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator resumes a stalled address rebuild.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * Queues the stalled rebuild's next part, and says whether it did.
     */
    protected function perform(OperationInput $input): bool
    {
        $shown = (array) Cache::get(RecomputeAddresses::PROGRESS, []);
        $rebuild = $shown['rebuild'] ?? null;

        if (! is_string($rebuild) || $rebuild === '' || ($shown['running'] ?? false) !== true) {
            return false;
        }

        $state = Cache::get(RecomputeAddresses::PROGRESS.'.'.$rebuild);

        if (! is_array($state) || ($state['running'] ?? false) !== true || now()->getTimestamp() - (int) ($state['moved'] ?? now()->getTimestamp()) < self::STALLED_AFTER) {
            return false;
        }

        $part = RecomputeAddresses::resuming($rebuild, $state);

        if ($part === null || ! self::willResume($rebuild, $state) || $this->queued($rebuild)) {
            return false;
        }

        Cache::put(RecomputeAddresses::PROGRESS.'.'.$rebuild, [...$state, 'moved' => now()->getTimestamp(), 'resumed' => (int) ($state['resumed'] ?? 0) + 1], now()->addDay());
        Cache::lock(UniqueLock::getKey($part))->forceRelease();
        dispatch($part);

        return true;
    }

    /**
     * Whether a stalled rebuild with this cursor is still resumed: it is on a database queue (a lock on Redis may be live), it can be, it has been queued again fewer than
     * three times, and no part of it has failed since it last moved.
     *
     * @param  array<string, mixed>  $state  the rebuild's cursor
     */
    public static function willResume(string $rebuild, array $state): bool
    {
        if (config('queue.connections.'.config('queue.default').'.driver') !== 'database' || RecomputeAddresses::resuming($rebuild, $state) === null || (int) ($state['resumed'] ?? 0) >= self::MOST_RESUMES) {
            return false;
        }

        $since = CarbonImmutable::createFromTimestamp((int) ($state['moved'] ?? 0));

        try {
            return ! DB::table((string) config('queue.failed.table', 'failed_jobs'))
                ->where('payload', 'like', '%'.$rebuild.'%')->where('failed_at', '>=', $since)->exists();
        } catch (QueryException) {
            return true;
        }
    }

    /**
     * Whether a part of the rebuild waits on, or is taken from, a database queue.
     */
    private function queued(string $rebuild): bool
    {
        foreach (['database', 'database-long'] as $queue) {
            $connection = config("queue.connections.{$queue}.connection");
            $connection = is_string($connection) ? $connection : (string) config('database.default');
            $table = (string) config("queue.connections.{$queue}.table", 'jobs');

            if (DB::connection($connection)->table($table)->where('payload', 'like', '%'.$rebuild.'%')->exists()) {
                return true;
            }
        }

        return false;
    }
}
