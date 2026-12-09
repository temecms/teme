<?php

/**
 * Records one batch of Regenerate copies (issue 1012): the cursor moved
 * forward, never back, the count added, and the state it ends in. Only the
 * run's own batches write it, as a person who may change the Media settings
 * or as the operator.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\Input\RecordMediaRegenerationStepInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;

final class RecordMediaRegenerationStep extends BaseOperation
{
    public function __construct(private Actors $actors) {}

    protected function authorize(OperationInput $input): void
    {
        $actorId = $input->actorId();

        if ($actorId === null ? ! Operator::isPresent() : $this->actors->find($actorId)?->can(RegenerateMediaCopies::ABILITY) !== true) {
            throw new AuthorizationException('Not permitted to regenerate copies.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return bool whether the run took the step: false when it is gone or already finished
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RecordMediaRegenerationStepInput $input */
        $run = MediaRegeneration::query()->lockForUpdate()->find($input->runId);

        if ($run === null || $run->state === 'finished') {
            return false;
        }

        $run->update([
            // ULIDs sort as their strings do.
            'cursor' => $input->cursor !== null && ($run->cursor === null || strcmp($input->cursor, $run->cursor) > 0) ? $input->cursor : $run->cursor,
            'done' => $run->done + $input->handled,
            'state' => $input->state,
            'ended_at' => $input->state === 'finished' ? CarbonImmutable::now() : null,
        ]);

        return true;
    }
}
