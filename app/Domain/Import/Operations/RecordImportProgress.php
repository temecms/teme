<?php

/**
 * Records how far a running import's phase has got, on its phase log (issue 988). The attempt's token is checked under the run's lock, so a stopped or superseded attempt records nothing.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Input\RecordImportProgressInput;
use App\Domain\Import\Tracking\PhaseLog;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Teme\Contracts\Operations\OperationInput;

final class RecordImportProgress extends BaseOperation
{
    use AuthorizesImports;

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RecordImportProgressInput $input */
        if (! Str::isUlid($input->runId)) {
            throw new InvalidArgumentException('An import run needs a run ID.');
        }

        if ($input->done < 0 || ($input->total !== null && $input->total < 0)) {
            throw new InvalidArgumentException('A count of imported objects can’t be negative.');
        }
    }

    protected function perform(OperationInput $input): bool
    {
        /** @var RecordImportProgressInput $input */
        $run = ImportRun::query()->whereKey($input->runId)->lockForUpdate()->first();

        if ($run === null || $run->state !== ImportRunState::Running || $run->phase_token !== $input->token || $run->phase !== $input->phase) {
            return false;
        }

        $run->phase_log = PhaseLog::progress($run->phase_log, $input->phase, $input->done, $input->total, now());
        $run->save();

        return true;
    }
}
