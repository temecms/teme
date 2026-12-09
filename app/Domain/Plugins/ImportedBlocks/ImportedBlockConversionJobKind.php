<?php

/**
 * Convert all for imported plugin blocks as a kind of tracked job (issue
 * 970): retrying carries a run on from where it stopped, as whoever started
 * it; cancelling leaves nothing to drop, since the next batch's first report
 * stops it.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks;

use App\Domain\Jobs\JobKind;
use App\Domain\Jobs\JobRecord;
use App\Domain\Plugins\ImportedBlocks\Jobs\ConvertImportedBlocksBatch;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Support\Security\JobActor;

final readonly class ImportedBlockConversionJobKind implements JobKind
{
    /** The kind's key. */
    public const string KEY = 'plugins.convert-blocks';

    /** The run type its jobs carry, with the run's ID. */
    public const string RUN_TYPE = 'imported-block-conversion';

    public function key(): string
    {
        return self::KEY;
    }

    public function retry(JobRecord $job, ?string $actorId): void
    {
        $run = $job->runId === null ? null : ImportedBlockConversion::query()->find($job->runId);

        if ($run === null || $run->state === 'finished') {
            return;
        }

        // As whoever started it, so each article is theirs to change (I-392).
        ConvertImportedBlocksBatch::dispatch($run->id, JobActor::of($run->requested_by === null ? null : (string) $run->requested_by));
    }

    public function cancel(JobRecord $job, ?string $actorId): void
    {
        // Nothing is queued apart from the next batch, whose first report answers false for a cancelled job.
    }
}
