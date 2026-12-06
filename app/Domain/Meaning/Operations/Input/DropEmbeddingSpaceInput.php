<?php

/**
 * A space to delete, and who deletes it (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * What DropEmbeddingSpace is given: the space, and whether only a retired
 * one may go.
 */
final readonly class DropEmbeddingSpaceInput implements OperationInput
{
    public function __construct(
        public int $spaceId,
        public bool $onlyRetired,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
