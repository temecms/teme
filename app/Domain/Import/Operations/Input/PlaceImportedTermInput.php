<?php

/**
 * One imported category to put under its WordPress parent: the site, the
 * term's WordPress ID, and who is asking.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PlaceImportedTermInput implements OperationInput
{
    public function __construct(
        public string $sourceId,
        public string $objectId,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
