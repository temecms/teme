<?php

/**
 * One Dokploy service as the updater's driver moves it: a Compose service or one Application.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use Teme\Contracts\Updates\PartHealth;
use Teme\Contracts\Updates\PlatformRefused;

/**
 * Where Teme runs on Dokploy and how the driver moves it: a service with image settings, perhaps a Compose file and
 * one deploy. The driver reads and sets an image setting and the Compose file, asks Dokploy to deploy the
 * service, and watches the deployment and each part's health.
 */
interface DokployService
{
    /** A short name for people: "Dokploy". */
    public function name(): string;

    /**
     * Whether the updater runs as a service of its own, apart from the site, with an image of its own that a
     * release asks to restart; false when it runs in the same container as the site, which a release replaces whole.
     */
    public function hasUpdaterOfItsOwn(): bool;

    /**
     * The image the setting holds now, or null when Dokploy can't say.
     *
     * @throws PlatformRefused
     */
    public function image(ImageSetting $setting): ?string;

    /**
     * Sets that one setting to the image, every other setting kept exactly; deploys nothing.
     *
     * @throws PlatformRefused
     */
    public function setImage(ImageSetting $setting, string $image): void;

    /**
     * The service's compose file as Dokploy holds it, and whether Dokploy takes it from Git.
     *
     * @throws PlatformRefused
     */
    public function compose(): PlatformCompose;

    /**
     * Replaces the service's compose file with this text, every setting kept; deploys nothing. Refuses a file
     * Dokploy takes from Git.
     *
     * @throws PlatformRefused
     */
    public function setCompose(string $compose): void;

    /**
     * Asks Dokploy to deploy the whole service with the settings it holds; returns once asked.
     *
     * @throws PlatformRefused
     */
    public function deploy(string $title): void;

    /**
     * The service's newest deployment, or null when it has none.
     *
     * @throws PlatformRefused
     */
    public function latestDeployment(): ?PlatformDeployment;

    /**
     * Whether each long-running part's container runs and passes its health check now, read once for all four.
     *
     * @return array<string, PartHealth> keyed by Part's value: web, worker, worker-long, scheduler
     *
     * @throws PlatformRefused
     */
    public function health(): array;
}
