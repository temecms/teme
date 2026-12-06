<?php

/**
 * Switching search by meaning off, keeping what was learned or removing it,
 * and who does it (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * What SwitchMeaningOff is given: whether to keep the vectors.
 */
final readonly class SwitchMeaningOffInput implements OperationInput
{
    public function __construct(
        public bool $keep,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
