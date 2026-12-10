<?php

/**
 * Registers connected accounts: the Settings page they are managed on.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Accounts\ConnectedAccountsGroup;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Settings\SettingsRegistrar;

final class ConnectedAccountsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(SettingsRegistrar::class)->group(ConnectedAccountsGroup::group());
    }
}
