<?php

/**
 * What a sync of the figures cache is told: who asks, and what the provider answered, filled in before the transaction opens.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations\Input;

use App\Domain\Figures\FiguresFetched;
use Teme\Contracts\Operations\OperationInput;

final readonly class SyncFiguresInput implements OperationInput
{
    public function __construct(
        public ?string $actorId = null,
        public ?FiguresFetched $fetched = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    /**
     * The same ask, with what the provider answered.
     */
    public function withFetched(?FiguresFetched $fetched): self
    {
        return new self($this->actorId, $fetched);
    }
}
