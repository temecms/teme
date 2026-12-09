<?php

/**
 * Tells the run's phase log how far a list phase has got, at most once in five seconds for each run, so a fast phase never makes a write for every page (issue 988).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Jobs\Concerns;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Input\RecordImportProgressInput;
use App\Domain\Import\Operations\RecordImportProgress;
use App\Domain\Import\Queries\PhaseProgress;
use Illuminate\Support\Facades\Cache;

trait ReportsProgress
{
    /** The seconds between two writes of one run's progress. */
    public const int PROGRESS_EVERY = 5;

    private function reportProgress(ImportRun $run, string $phase, ?string $actorId): void
    {
        if (! Cache::add("import-progress:{$run->id}", 1, self::PROGRESS_EVERY)) {
            return;
        }

        $progress = app(PhaseProgress::class)->of($run, $phase);

        if ($progress !== null) {
            app(RecordImportProgress::class)->execute(new RecordImportProgressInput((string) $run->id, (string) $run->phase_token, $phase, $progress['done'], $progress['total'], $actorId));
        }
    }
}
