<?php

/**
 * What a host driver implements so Teme's updater can move a site between releases on that host.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use Teme\Contracts\Settings\Setting;

/**
 * The one interface a host driver implements. The admin's Update button asks the updater, and the updater asks the
 * driver of the host that runs the site to start a release and to say how that deployment goes. Everything else an
 * update does, the backup, proving the new version answers and switching back, is Teme's own and needs nothing
 * from the driver. A driver is a package built into the image and named by `TEME_UPDATER_PLATFORM`, never an
 * extension installed from the admin.
 *
 * @since next
 */
interface UpdaterPlatform
{
    /**
     * The host's name for people, for example "Dokploy".
     *
     * @since next
     */
    public function name(): string;

    /**
     * Asks the host to run this Teme release and returns the host's id for the deployment it began. Switching back
     * is starting the old version: core passes the id of the deployment it replaces then, for a driver that kept
     * something there to put back.
     *
     * @param  string  $version  the release to run, for example "1.10.0"
     * @param  string  $title  a short line for the host's own deployment list
     * @param  string|null  $replacing  the id this driver gave the deployment being replaced when switching back; null otherwise
     *
     * @throws PlatformRefused when the host or the driver's own guard refuses; nothing is left half changed
     *
     * @since next
     */
    public function start(string $version, string $title, ?string $replacing = null): string;

    /**
     * The deployment with that id, or the host's newest when $id is null; null when the host has none.
     *
     * @throws PlatformUnreadable when the host can't be read just now
     *
     * @since next
     */
    public function deployment(?string $id = null): ?Deployment;

    /**
     * Proves the address and the token work, without deploying anything.
     *
     * @return string|null null when they work, otherwise Teme's own sentence saying what to fix
     *
     * @since next
     */
    public function check(): ?string;

    /**
     * The settings this driver needs, such as its address and its token. Core shows them on Settings › Updates and
     * keeps them as it keeps any setting. A token is `Setting::secret()` with its environment variable.
     *
     * @return list<Setting>
     *
     * @since next
     */
    public function settings(): array;
}
