<?php

/**
 * What `AttachImportFile` needs: a WordPress export file already on this
 * server, and who is attaching it (null for the operator).
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AttachImportFileInput implements OperationInput
{
    public function __construct(
        public string $path,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
