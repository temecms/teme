<?php

/**
 * Uses a proposal the person chose: a change is written as one new working
 * revision through SaveDraft, a draft is made through CreateDraft, each
 * marked as the assistant's and attributed to the person. Only the person it
 * was proposed to uses it, while they hold ai.use. It is judged by what is
 * true now: a change to an item saved since it was proposed settles as out
 * of date and writes nothing, and one the person may no longer make settles
 * as not permitted. The proposal's text is dropped when it settles.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations;

use App\Domain\Ai\Proposals\Exceptions\ProposalAlreadySettled;
use App\Domain\Ai\Proposals\Models\AiProposal;
use App\Domain\Ai\Proposals\Operations\Input\UseAiProposalInput;
use App\Domain\Ai\Proposals\ProposalState;
use App\Domain\Ai\Proposals\UsedProposal;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Operations\OperationInput;

final class UseAiProposal extends BaseOperation
{
    public function __construct(private readonly Actors $actors) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var UseAiProposalInput $input */
        $user = $this->actors->find($input->actorId());
        $proposal = AiProposal::query()->find($input->proposalId);

        // Someone else's proposal is as good as none.
        if ($user === null || $proposal === null || $proposal->user_id !== (int) $user->getKey() || ! $user->can('ai.use')) {
            throw new AuthorizationException('Only the person a proposal is for uses it, while they may use AI.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    protected function perform(OperationInput $input): UsedProposal
    {
        /** @var UseAiProposalInput $input */
        // Locked first, so a second Use waits and then finds it settled.
        $proposal = AiProposal::query()->lockForUpdate()->findOrFail($input->proposalId);

        if ($proposal->state !== ProposalState::Waiting) {
            throw new ProposalAlreadySettled;
        }

        $user = $this->actors->find($input->actorId());

        if ($user === null || $proposal->expires_at->isPast()) {
            return $this->settle($proposal, ProposalState::Expired);
        }

        return $proposal->kind === 'change' ? $this->useChange($proposal, $user) : $this->useDraft($proposal, $user);
    }

    private function useChange(AiProposal $proposal, User $user): UsedProposal
    {
        $content = Content::query()->lockForUpdate()->find($proposal->content_id);

        // Saved since it was proposed: the person's own newer work wins.
        if ($content === null || $content->working_revision_id !== $proposal->base_revision_id) {
            return $this->settle($proposal, ProposalState::Stale, contentId: $content?->id);
        }

        // What the person may do now, not when it was proposed.
        if (! Gate::forUser($user)->allows('update', $content)) {
            return $this->settle($proposal, ProposalState::Denied);
        }

        $changes = (array) $proposal->changes;

        /** @var Content $saved */
        $saved = app(SaveDraft::class)->execute(new SaveDraftInput(
            (string) $content->id,
            (string) ($changes['title'] ?? ''),
            (array) ($changes['document'] ?? []),
            (array) ($changes['fields'] ?? []),
            (string) $proposal->base_revision_id,
            (string) $user->getKey(),
            array_values((array) ($changes['terms'] ?? [])),
            kind: 'ai',
        ));

        return $this->settle($proposal, ProposalState::Used, $saved->working_revision_id, (string) $saved->id);
    }

    private function useDraft(AiProposal $proposal, User $user): UsedProposal
    {
        if (! Gate::forUser($user)->allows('create', [Content::class, $proposal->content_type])) {
            return $this->settle($proposal, ProposalState::Denied);
        }

        $changes = (array) $proposal->changes;

        /** @var Content $made */
        $made = app(CreateDraft::class)->execute(new CreateDraftInput(
            $proposal->content_type,
            (string) ($changes['title'] ?? ''),
            (array) ($changes['document'] ?? []),
            (array) ($changes['fields'] ?? []),
            (string) $user->getKey(),
            array_values((array) ($changes['terms'] ?? [])),
            kind: 'ai',
        ));

        return $this->settle($proposal, ProposalState::Used, $made->working_revision_id, (string) $made->id);
    }

    private function settle(AiProposal $proposal, ProposalState $state, ?string $revisionId = null, ?string $contentId = null): UsedProposal
    {
        $proposal->forceFill([
            'state' => $state,
            'changes' => null,
            'revision_id' => $revisionId,
            'content_id' => $contentId ?? $proposal->content_id,
            'settled_at' => CarbonImmutable::now(),
        ])->save();

        return new UsedProposal($state, $revisionId, $contentId ?? $proposal->content_id);
    }
}
