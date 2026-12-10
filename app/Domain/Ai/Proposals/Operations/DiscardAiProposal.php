<?php

/**
 * Puts a proposal aside: it settles as discarded and its text is dropped.
 * Only the person it was proposed to may.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations;

use App\Domain\Ai\Proposals\Exceptions\ProposalAlreadySettled;
use App\Domain\Ai\Proposals\Models\AiProposal;
use App\Domain\Ai\Proposals\Operations\Input\DiscardAiProposalInput;
use App\Domain\Ai\Proposals\ProposalState;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;

final class DiscardAiProposal extends BaseOperation
{
    public function __construct(private readonly Actors $actors) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var DiscardAiProposalInput $input */
        $user = $this->actors->find($input->actorId());
        $proposal = AiProposal::query()->find($input->proposalId);

        if ($user === null || $proposal === null || $proposal->user_id !== (int) $user->getKey() || ! $user->can('ai.use')) {
            throw new AuthorizationException('Only the person a proposal is for puts it aside, while they may use AI.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    protected function perform(OperationInput $input): bool
    {
        /** @var DiscardAiProposalInput $input */
        $proposal = AiProposal::query()->lockForUpdate()->findOrFail($input->proposalId);

        if ($proposal->state !== ProposalState::Waiting) {
            throw new ProposalAlreadySettled;
        }

        $proposal->forceFill(['state' => ProposalState::Discarded, 'changes' => null, 'settled_at' => CarbonImmutable::now()])->save();

        return true;
    }
}
