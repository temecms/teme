<?php

/**
 * Writes a run's phase log when a phase starts or the run ends, on the run row the Operation already holds locked (issue 988).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Concerns;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Tracking\PhaseLog;

trait LogsPhases
{
    /**
     * Ends the open entry and starts one for $phase; a null phase only ends it.
     */
    private function logPhase(ImportRun $run, ?string $phase): void
    {
        $run->phase_log = $phase === null
            ? PhaseLog::close($run->phase_log, now())
            : PhaseLog::open($run->phase_log, $phase, now());
    }
}
