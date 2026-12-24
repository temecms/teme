<?php

/**
 * Asking the installer to look for newer versions now.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AskForUpdateCheckInput implements OperationInput
{
    public function __construct(private ?string $actorId) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
