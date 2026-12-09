<?php

/**
 * One batch of a conversion run: where it got to and how it went.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordImportedBlockConversionStepInput implements OperationInput
{
    /**
     * @param  string|null  $after  the last article the batch reached, or null when it reached none
     * @param  int  $handled  the blocks the batch looked at
     * @param  int  $failed  the blocks left as they were
     * @param  string  $state  running, stopped or finished
     */
    public function __construct(
        public string $runId,
        public ?string $after,
        public int $handled,
        public int $failed,
        public string $state = 'running',
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
