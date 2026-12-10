<?php

/**
 * What `UseAiProposal` needs: which proposal, and the person using it.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class UseAiProposalInput implements OperationInput
{
    public function __construct(
        public string $proposalId,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
