<?php

/**
 * What RetryFailedJobs needs: who is asking.
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RetryFailedJobsInput implements OperationInput
{
    public function __construct(public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
