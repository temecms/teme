<?php

/**
 * Who asks for the tables of search by meaning to be made: the operator at
 * the shell, or a person who manages the AI settings.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PrepareEmbeddingsInput implements OperationInput
{
    public function __construct(public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
