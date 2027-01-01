<?php

/**
 * Who asks for a look at Teme's releases now.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AskForReleaseCheckInput implements OperationInput
{
    public function __construct(private ?string $actorId) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
