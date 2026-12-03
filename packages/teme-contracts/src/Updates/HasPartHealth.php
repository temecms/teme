<?php

/**
 * A driver that can read each part's health on its host.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * Implemented on the same class as UpdaterPlatform by a driver that can read each Teme part's container health.
 * Core waits on it for the workers and the scheduler. Without it those steps are the host's: they pass once the
 * deployment has succeeded.
 *
 * @since 1.10.0
 */
interface HasPartHealth
{
    /**
     * Whether each long-running part runs and passes its health check now, read once for all four.
     *
     * @return array<string, PartHealth> keyed by part: web, worker, worker-long, scheduler
     *
     * @throws PlatformUnreadable when the host can't be read just now
     *
     * @since 1.10.0
     */
    public function health(): array;
}
