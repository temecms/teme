<?php

/**
 * What Settings › Media shows of Regenerate copies (issue 1012): the latest
 * run, how far it is, and whether it is going, stopped or finished, read from
 * its tracked job as well as its own row.
 *
 * @package Teme
 * @since   next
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
}
