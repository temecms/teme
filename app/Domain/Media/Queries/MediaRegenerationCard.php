<?php

/**
 * What Settings › Uploads and images shows of Regenerate copies (issue 1012): the latest
 * run, how far it is, and whether it is going, stopped or finished, read from
 * its tracked job as well as its own row.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\RegenerateMediaCopies;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MediaRegenerationCard
{
    /**
     * Returns the latest run and whether this person may start, stop or carry one on.
     *
     * @return array{run: array{id: string, state: string, done: int, total: int}|null, canChange: bool}
     */
    public static function for(User $viewer): array
    {
        $run = MediaRegeneration::query()->orderByDesc('id')->first();
        $job = $run?->tracked_job_id === null ? null : DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->value('state');

        $state = match (true) {
            $run === null => null,
            $run->state === 'finished' => 'finished',
            in_array($job, ['cancelled', 'failed'], true) || $run->state === 'stopped' => 'stopped',
            default => 'running',
        };

        return [
            'run' => $run === null ? null : ['id' => $run->id, 'state' => (string) $state, 'done' => $run->done, 'total' => $run->total],
            'canChange' => $viewer->can(RegenerateMediaCopies::ABILITY),
        ];
    }

    /**
     * Returns the latest run's ID and its tracked job's, or nulls when there has been none.
     *
     * @return array{run: string|null, job: string|null}
     */
    public static function latest(): array
    {
        $run = MediaRegeneration::query()->orderByDesc('id')->first();

        return ['run' => $run?->id, 'job' => $run?->tracked_job_id];
    }
}
