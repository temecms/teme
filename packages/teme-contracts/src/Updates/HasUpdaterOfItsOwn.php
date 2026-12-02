<?php

/**
 * A driver whose host runs the updater as a service of its own.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * Implemented on the same class as UpdaterPlatform by a driver whose host runs the updater apart from the site,
 * on an image of its own, so a release has to ask the host to restart it. Without it the updater is taken to run
 * in the site's container, which a release replaces whole, and the update ends once the site is proven.
 *
 * @since next
 */
interface HasUpdaterOfItsOwn
{
    /**
     * Whether this host runs the updater apart from the site; false when it runs in the site's container.
     *
     * @since next
     */
    public function hasUpdaterOfItsOwn(): bool;

    /**
     * Asks the host to restart the updater on this release and returns the host's id for the deployment it began.
     * Core asks once more if the host lists nothing, and never waits on the updater replacing itself.
     *
     * @param  string  $version  the release the updater should run
     * @param  string  $title  a short line for the host's own deployment list
     *
     * @throws PlatformRefused when the host refuses; the update is still done, and says the updater didn't move
     *
     * @since next
     */
    public function startUpdater(string $version, string $title): string;
}
