<?php

/**
 * Registers the management API (docs/proposals/management-api.md): its
 * settings group, drawn as its own tab under Settings.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\ManageApi\ManageApiSettings;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Teme\Contracts\Settings\SettingsRegistrar;

final class ManageApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Passport's own addresses are never opened: Teme opens the few an app needs itself.
        Passport::ignoreRoutes();
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistrar::class)->group(ManageApiSettings::group());
    }
}
