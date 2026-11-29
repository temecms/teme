<?php

/**
 * What FailJob needs: the job, what went wrong, who is reporting, and
 * whether the failure is for good (no retry wording or inbox action).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class FailJobInput implements OperationInput
{
    public function __construct(
        public string $jobId,
        public string $message,
        public ?string $actorId = null,
        public bool $permanent = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
