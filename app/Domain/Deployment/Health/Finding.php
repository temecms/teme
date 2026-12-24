<?php

/**
 * One thing a doctor's check found: how serious it is, what it is in one
 * sentence, and, when something is wrong, how to fix it in another.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health;

final readonly class Finding
{
    public function __construct(
        public Severity $severity,
        public string $message,
        public ?string $fix = null,
        /** The check itself couldn't run, so what it looks at may only be starting: a deploy waits a little for it (issue 1353). */
        public bool $couldNotRun = false,
    ) {}
}
