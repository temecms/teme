<?php

/**
 * The input to RecordMediaRegenerationStep: one batch's last image and how
 * many it handled, and whether the run ended or was stopped.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordMediaRegenerationStepInput implements OperationInput
{
    /**
     * @param  string  $state  running, stopped or finished
     */
    public function __construct(
        public string $runId,
        public ?string $cursor,
        public int $handled,
        public string $state = 'running',
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
