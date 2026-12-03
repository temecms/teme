<?php

/**
 * What a host driver implements so Teme's updater can move a site between releases on that host.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use Teme\Contracts\Settings\Setting;

/**
 * The one interface a host driver implements. The admin's Update button asks the updater, and the updater asks the
 * driver of the host that runs the site to start a release and to say how its newest deployment goes. Everything else an
 * update does, the backup, proving the new version answers and switching back, is Teme's own and needs nothing
 * from the driver. A driver is a package built into the image and named by `TEME_UPDATER_PLATFORM`, never an
 * extension installed from the admin.
 *
 * @since 1.10.0
 */
interface UpdaterPlatform
{
    /**
     * The host's name for people, for example "Dokploy".
     *
     * @since 1.10.0
     */
    public function name(): string;

    /**
     * Asks the host to run the release in `$start`. The driver does its own checks first and changes nothing if one
     * fails; then it calls `$start->began()` once, on a first ask, with any text a switch back will need, and then
     * changes the host and deploys. A switch back is an ask for the old release with `again` set and that text in
     * `$start->undo`. Core records which deployment the host listed before it asked and counts the newest one
     * after it.
     *
     * @throws PlatformRefused when the host or the driver's own guard refuses. Before `began()`, or when the driver
     *                         has put back what it changed, a plain refusal; once the host was asked to deploy,
     *                         `PlatformRefused::afterAsking()`, which has the updater switch the site back
     *
     * @since 1.10.0
     */
    public function start(Start $start): void;

    /**
     * The host's newest deployment, or null when it has none. Core compares it with the one it saw before it asked.
     *
     * @throws PlatformUnreadable when the host can't be read just now
     *
     * @since 1.10.0
     */
    public function deployment(): ?Deployment;

    /**
     * Proves the address and the token work, without deploying anything.
     *
     * @return string|null null when they work, otherwise Teme's own sentence saying what to fix
     *
     * @since 1.10.0
     */
    public function check(): ?string;

    /**
     * The settings this driver needs, such as its address and its token. Core shows them on Settings › Updates and
     * keeps them as it keeps any setting. A token is `Setting::secret()` with its environment variable.
     *
     * @return list<Setting>
     *
     * @since 1.10.0
     */
    public function settings(): array;
}
