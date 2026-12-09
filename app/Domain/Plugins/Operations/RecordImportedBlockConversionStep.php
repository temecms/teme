<?php

/**
 * Records one batch of a conversion run (issue 970): how far it got, how
 * many blocks it looked at and how many it left as they were.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\RecordImportedBlockConversionStepInput;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Teme\Contracts\Operations\OperationInput;

final class RecordImportedBlockConversionStep extends BaseOperation
{
    use AuthorizesPluginChanges;

    protected function validate(OperationInput $input): void {}

    /**
     * @return bool whether the run took the step: false when it is gone or already finished
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RecordImportedBlockConversionStepInput $input */
        $run = ImportedBlockConversion::query()->lockForUpdate()->find($input->runId);

        if ($run === null || $run->state === 'finished') {
            return false;
        }

        $run->update([
            // ULIDs sort as their strings do.
            'after' => $input->after !== null && ($run->after === null || strcmp($input->after, $run->after) > 0) ? $input->after : $run->after,
            'done' => $run->done + $input->handled,
            'failed' => $run->failed + $input->failed,
            'state' => $input->state,
            'ended_at' => $input->state === 'finished' ? CarbonImmutable::now() : null,
        ]);

        return true;
    }
}
