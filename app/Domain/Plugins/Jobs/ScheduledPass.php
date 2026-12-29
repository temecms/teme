<?php

/**
 * Marks the time in which scheduled publications go live. The pass runs as
 * the operator, but what plugins queue meanwhile answers what a person
 * scheduled, not a command somebody typed: their jobs run as the
 * administrator who enabled the plugin, as a schedule's do (issue 1916).
 *
 * @package Teme
 * @since   4.12.3
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Jobs;

use Closure;

final class ScheduledPass
{
    private bool $running = false;

    /**
     * Runs $work inside the pass and returns what it returns.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     *
     * @return T
     */
    public function during(Closure $work): mixed
    {
        $this->running = true;

        try {
            return $work();
        } finally {
            $this->running = false;
        }
    }

    public function isRunning(): bool
    {
        return $this->running;
    }
}
