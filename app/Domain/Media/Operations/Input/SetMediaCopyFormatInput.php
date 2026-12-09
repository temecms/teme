<?php

/**
 * The input to SetMediaCopyFormat: the format copies are made in from now on,
 * and who sets it, a person's ID or null for the operator at the shell.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SetMediaCopyFormatInput implements OperationInput
{
    public function __construct(public string $format, public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
