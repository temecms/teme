<?php

/**
 * Thrown by a job handler to end the run for good, without another try.
 *
 * @package Teme
 * @since   1.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Jobs;

use RuntimeException;

/**
 * Thrown by a job handler to end the run for good, without another try.
 *
 * @since 1.9.0
 */
final class JobFailed extends RuntimeException
{
    /**
     * Ends this run as failed with this reason (first line, at most 200
     * characters, or "It failed." when blank), with no retry, whatever
     * `tries` says.
     *
     * @since 1.9.0
     */
    public static function permanently(string $reason): self
    {
        return new self($reason);
    }
}
