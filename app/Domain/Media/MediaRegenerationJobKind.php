<?php

/**
 * Regenerate copies as a kind of tracked job (issue 1012): retrying carries
 * a stopped run on from its cursor, as the person who started it; cancelling
 * leaves nothing to drop, since the next batch's first report stops it.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Jobs\JobKind;
use App\Domain\Jobs\JobRecord;
use App\Domain\Media\Jobs\RegenerateMediaCopiesBatch;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Support\Security\JobActor;

final readonly class MediaRegenerationJobKind implements JobKind
{
    /** The kind's key. */
    public const string KEY = 'media.regenerate';

    /** The run type its jobs carry, with the run's ID. */
    public const string RUN_TYPE = 'media-regenerate';

    public function key(): string
    {
        return self::KEY;
    }

    public function retry(JobRecord $job, ?string $actorId): void
    {
        $run = $job->runId === null ? null : MediaRegeneration::query()->find($job->runId);

        if ($run === null || $run->state === 'finished') {
            return;
        }

        // As whoever started it, so each record is theirs to make (I-392).
        RegenerateMediaCopiesBatch::dispatch($run->id, JobActor::of($run->requested_by === null ? null : (string) $run->requested_by));
    }

    public function cancel(JobRecord $job, ?string $actorId): void
    {
        // Nothing is queued apart from the next batch, whose first report answers false for a cancelled job.
    }
}
