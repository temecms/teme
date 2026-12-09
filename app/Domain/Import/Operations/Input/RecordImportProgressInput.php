<?php

/**
 * What `RecordImportProgress` needs: the run, its attempt's token, the phase and how far it has got.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordImportProgressInput implements OperationInput
{
    public function __construct(
        public string $runId,
        public string $token,
        public string $phase,
        public int $done,
        public ?int $total,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
