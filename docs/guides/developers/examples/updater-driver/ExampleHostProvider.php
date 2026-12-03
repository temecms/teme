<?php

/**
 * Registers the example driver under the name `example-host`.
 *
 * @package TemeExamples
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace TemeExamples\UpdaterDriver;

use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

final class ExampleHostProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(UpdaterPlatformRegistrar::class, function (UpdaterPlatformRegistrar $platforms): void {
            $platforms->register('example-host', fn () => new ExampleHostDriver($this->app->make(SecretReader::class), new ExampleHostApi));
        });
    }
}
