<?php

/**
 * A run that moved many items to the trash and can still be undone by the
 * person who started it (issue 1376): it has ended, nobody has undone it, and
 * it moved something.
 *
 * @package Teme
 * @since   3.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class UndoableRun
{
    /** How long the list offers the undo; the trash itself keeps the items far longer. */
    private const int OFFERED_MINUTES = 15;

    /** The run's ID when this person may undo it, else null. */
    public static function find(string $runId, string $personId, string $type): ?string
    {
        $id = self::ended($personId, $type)->where('bulk_runs.id', $runId)->value('bulk_runs.id');

        return $id === null ? null : (string) $id;
    }

    /**
     * The person's latest run over this type's list, while the list offers to
     * undo it, with how many items it moved.
     *
     * @return array{id: string, count: int}|null
     */
    public static function latest(string $personId, string $type): ?array
    {
        $id = self::ended($personId, $type)
            ->where('tracked_jobs.ended_at', '>', now()->subMinutes(self::OFFERED_MINUTES))
            ->orderByDesc('bulk_runs.id')
            ->value('bulk_runs.id');

        return $id === null ? null : ['id' => (string) $id, 'count' => self::count((string) $id)];
    }

    /** How many items the run moved. */
    public static function count(string $runId): int
    {
        return DB::table('bulk_run_items')->where('run_id', $runId)->count();
    }

    private static function ended(string $personId, string $type): Builder
    {
        return DB::table('bulk_runs')
            ->join('tracked_jobs', 'tracked_jobs.id', '=', 'bulk_runs.tracked_job_id')
            ->where('bulk_runs.user_id', (int) $personId)
            ->where('bulk_runs.content_type', $type)
            ->where('bulk_runs.action', 'trash')
            ->whereIn('tracked_jobs.state', ['finished', 'cancelled'])
            ->whereNotExists(fn (Builder $query): Builder => $query->from('bulk_runs as undone')->whereColumn('undone.undoes', 'bulk_runs.id'))
            ->whereExists(fn (Builder $query): Builder => $query->from('bulk_run_items')->whereColumn('bulk_run_items.run_id', 'bulk_runs.id'));
    }
}
