<?php

/**
 * Takes back a used change: the revision it was based on is restored as a new
 * working revision, but only while the revision the proposal wrote is still
 * the item's working one. If the item was saved again since, nothing is
 * changed and the save is refused as stale. The person's autosaves are kept.
 * Only the person it was proposed to may.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations;

use App\Domain\Ai\Proposals\Models\AiProposal;
use App\Domain\Ai\Proposals\Operations\Input\UndoAiProposalInput;
use App\Domain\Ai\Proposals\ProposalState;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\RestoreRevisionInput;
use App\Domain\Contents\Operations\RestoreRevision;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class UndoAiProposal extends BaseOperation
{
    public function __construct(private readonly Actors $actors) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var UndoAiProposalInput $input */
        $user = $this->actors->find($input->actorId());
        $proposal = AiProposal::query()->find($input->proposalId);

        // Someone else's proposal is as good as none.
        if ($user === null || $proposal === null || $proposal->user_id !== (int) $user->getKey() || ! $user->can('ai.use')) {
            throw new AuthorizationException('Only the person a proposal is for undoes it, while they may use AI.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var UndoAiProposalInput $input */
        $proposal = AiProposal::query()->findOrFail($input->proposalId);

        if ($proposal->undone_at !== null) {
            throw ValidationException::withMessages(['proposal' => __('This change was already undone.')]);
        }

        if ($proposal->state !== ProposalState::Used || $proposal->kind !== 'change' || $proposal->revision_id === null || $proposal->base_revision_id === null || $proposal->content_id === null) {
            throw ValidationException::withMessages(['proposal' => __('Only a change that was used can be undone.')]);
        }
    }

    protected function perform(OperationInput $input): Content
    {
        /** @var UndoAiProposalInput $input */
        $proposal = AiProposal::query()->lockForUpdate()->findOrFail($input->proposalId);

        if ($proposal->undone_at !== null) {
            throw ValidationException::withMessages(['proposal' => __('This change was already undone.')]);
        }

        // The restore saves against the revision the proposal wrote, so a save since refuses it.
        $restored = app(RestoreRevision::class)->execute(new RestoreRevisionInput(
            (string) $proposal->content_id,
            (string) $proposal->base_revision_id,
            $input->actorId(),
            expectedRevisionId: (string) $proposal->revision_id,
            keepAutosaves: true,
        ));

        $proposal->forceFill(['undone_at' => CarbonImmutable::now()])->save();

        return $restored;
    }
}
