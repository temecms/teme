<?php

/**
 * One plugin's settings, handed over in a run, and what became of them.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use App\Domain\Import\ImportOutcome;
use Teme\Contracts\Operations\OperationInput;

final readonly class RecordPluginOptionsInput implements OperationInput
{
    public function __construct(
        public string $sourceId,
        public string $runId,
        public string $code,
        public ImportOutcome $outcome,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
