<?php

/**
 * The model to learn the published items with, and who starts it (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * What StartMeaning is given: a model, written provider:model.
 */
final readonly class StartMeaningInput implements OperationInput
{
    public function __construct(
        public string $model,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
