<?php

/**
 * Registers the two Dokploy drivers of Teme's updater under their names.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

/**
 * Registers `dokploy` (one Compose service) and `dokploy-application` (one Application), and merges the drivers' own
 * configuration under the keys earlier releases read. `dokploy-application` is also the choice of a container that
 * runs every role and was given a Dokploy App Name, when `TEME_UPDATER_PLATFORM` names nothing.
 *
 * @since 1.0.0
 */
final class UpdaterDokployServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/dokploy.php', 'teme.updater.dokploy');

        $this->callAfterResolving(UpdaterPlatformRegistrar::class, function (UpdaterPlatformRegistrar $platforms): void {
            $platforms->register('dokploy', fn (): DokployDriver => $this->driver(DokployPlatform::class));
            $platforms->register(
                'dokploy-application',
                fn (): DokployDriver => $this->driver(DokployApplicationPlatform::class),
                fn (): bool => config('teme.role') === 'all' && is_string(config('teme.updater.dokploy.app_name')) && config('teme.updater.dokploy.app_name') !== '',
            );
        });
    }

    /**
     * @param  class-string<DokployService>  $service
     */
    private function driver(string $service): DokployDriver
    {
        /** @var Application $app */
        $app = $this->app;

        return new DokployDriver($app->make($service), $app->make(ComposeTemplate::class));
    }
}
