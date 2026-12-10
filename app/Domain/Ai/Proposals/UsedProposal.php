<?php

/**
 * How using a proposal ended: the state it settled in, and the revision and
 * item it wrote when it was used.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals;

final readonly class UsedProposal
{
    public function __construct(
        public ProposalState $state,
        public ?string $revisionId = null,
        public ?string $contentId = null,
    ) {}
}
