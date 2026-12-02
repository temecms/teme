<?php

/**
 * Registers the Status banner that tells administrators a newer Teme release exists (I-221), and the host driver the updater moves Teme through.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Settings\SettingsRegistry;
use App\Domain\Status\Checks\UpdateAvailable;
use App\Domain\Status\StatusChecks;
use App\Domain\Updates\Updater\UpdaterPlatforms;
use App\Domain\Updates\UpdatesSettings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

final class UpdatesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Host drivers are packages in the image: each registers its names here from its own provider, whenever this is built.
        $this->app->scoped(UpdaterPlatforms::class);
        $this->app->alias(UpdaterPlatforms::class, UpdaterPlatformRegistrar::class);

        // No platform until one is set up (I-3326): the updater then ends a request saying to update by hand.
        $this->app->bind(UpdaterPlatform::class, fn (Application $app): UpdaterPlatform => $app->make(UpdaterPlatforms::class)->platform());
    }

    public function boot(): void
    {
        $this->app->make(StatusChecks::class)->register(UpdateAvailable::class);

        // Settings › Updates shows what the chosen driver declares, built again when the choice changes.
        $this->app->make(SettingsRegistry::class)->derive(
            UpdatesSettings::GROUP,
            fn () => UpdatesSettings::group($this->app->make(UpdaterPlatforms::class)->platform()->settings()),
            fn (): string => (string) $this->app->make(UpdaterPlatforms::class)->chosen(),
        );
    }
}
