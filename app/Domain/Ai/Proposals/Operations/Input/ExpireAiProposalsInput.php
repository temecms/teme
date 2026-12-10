<?php

/**
 * What `ExpireAiProposals` needs: the instant to judge by, and how many to settle at most.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations\Input;

use Carbon\CarbonInterface;
use Teme\Contracts\Operations\OperationInput;

final readonly class ExpireAiProposalsInput implements OperationInput
{
    public function __construct(
        public CarbonInterface $now,
        public int $limit = 1000,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
