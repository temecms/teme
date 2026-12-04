<?php

/**
 * Registers the Stackstead driver of Teme's updater under its name.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

/**
 * Registers `stackstead`, merges the driver's configuration under `teme.updater.stackstead`, and loads the table that
 * remembers the deployments it started.
 *
 * @since 1.0.0
 */
final class UpdaterStacksteadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/stackstead.php', 'teme.updater.stackstead');

        $this->callAfterResolving(UpdaterPlatformRegistrar::class, function (UpdaterPlatformRegistrar $platforms): void {
            $platforms->register('stackstead', function (): StacksteadDriver {
                /** @var Application $app */
                $app = $this->app;

                return new StacksteadDriver(new StacksteadApi($app->make(SecretReader::class)), new DeploymentMemory);
            });
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
