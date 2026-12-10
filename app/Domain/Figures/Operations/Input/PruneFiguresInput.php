<?php

/**
 * What a prune of the figures cache is told: how far back to keep, and how much to delete in one go.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations\Input;

use Carbon\CarbonInterface;
use Teme\Contracts\Operations\OperationInput;

final readonly class PruneFiguresInput implements OperationInput
{
    public function __construct(
        public CarbonInterface $before,
        public int $limit = 5000,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
