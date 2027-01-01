<?php

/**
 * Deletes one chunk of jobs that ended before a moment, as the operator
 * (I-104: kept 90 days after they end), or of a schedule's runs past the last
 * few that went well (issue 2009); a job under way is never deleted, and a
 * scheduled one that failed is kept as long as any other.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Operations;

use App\Domain\Jobs\Operations\Input\PruneJobsInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Teme\Contracts\Operations\OperationInput;

final class PruneJobs extends BaseOperation
{
    /** The runs of each scheduled job kept once they went well, or were cancelled. */
    public const int SCHEDULED_KEPT = 10;

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator prunes the jobs.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PruneJobsInput $input */
        Validator::make(['limit' => $input->limit], ['limit' => ['required', 'integer', 'min:1', 'max:10000']])->validate();
    }

    protected function perform(OperationInput $input): int
    {
        /** @var PruneJobsInput $input */
        if ($input->scheduled) {
            return DB::delete(<<<'SQL'
                WITH ranked AS MATERIALIZED (
                    SELECT id, row_number() OVER (PARTITION BY owner, run_id ORDER BY created_at DESC, id DESC) AS place
                    FROM tracked_jobs
                    WHERE cause = 'schedule' AND state IN ('finished', 'cancelled')
                ), chunk AS MATERIALIZED (
                    SELECT j.id FROM tracked_jobs AS j
                    JOIN ranked AS r ON r.id = j.id
                    WHERE r.place > ?
                    LIMIT ?
                    FOR UPDATE OF j SKIP LOCKED
                )
                DELETE FROM tracked_jobs
                WHERE id IN (SELECT id FROM chunk)
                SQL, [self::SCHEDULED_KEPT, $input->limit]);
        }

        // One chunk, oldest first; a row another transaction holds is
        // skipped, never waited on, and the next run takes it.
        // The chunk is picked once, as its own materialised step: a subquery
        // the planner may run again for each row would skip the rows this
        // statement already changed and take more than a chunk.
        return DB::delete(<<<'SQL'
            WITH chunk AS MATERIALIZED (
                SELECT id FROM tracked_jobs
                WHERE ended_at IS NOT NULL AND ended_at < ?::timestamptz
                ORDER BY ended_at
                LIMIT ?
                FOR UPDATE SKIP LOCKED
            )
            DELETE FROM tracked_jobs
            WHERE id IN (SELECT id FROM chunk)
            SQL, [$input->endedBefore->format('Y-m-d H:i:s.uP'), $input->limit]);
    }
}
