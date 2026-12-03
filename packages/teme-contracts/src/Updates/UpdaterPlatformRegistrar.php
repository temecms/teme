<?php

/**
 * Where a driver package registers the names its drivers answer to.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use Closure;

/**
 * Where a driver package registers its driver from its own service provider, under the name
 * `TEME_UPDATER_PLATFORM` picks it by. Core builds a driver only when its name is chosen.
 *
 * @since 1.10.0
 */
interface UpdaterPlatformRegistrar
{
    /**
     * Registers a driver under a name.
     *
     * @param  string  $name  lower case letters, digits and dashes, for example "dokploy"
     * @param  Closure(): UpdaterPlatform  $make  builds the driver
     * @param  Closure(): bool|null  $automatic  when `TEME_UPDATER_PLATFORM` names nothing, this driver is chosen if this answers true
     *
     * @since 1.10.0
     */
    public function register(string $name, Closure $make, ?Closure $automatic = null): void;
}
