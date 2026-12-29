<?php

/**
 * Registers the management API (docs/proposals/management-api.md): its
 * settings group, drawn as its own tab under Settings, and how an app
 * connects to the site's MCP server by signing in (issue 1880).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\ManageApi\Apps\ConnectedApps;
use App\Domain\ManageApi\Apps\SigningKeys;
use App\Domain\ManageApi\ManageApiSettings;
use App\Http\Mcp\AppPermissionController;
use DateInterval;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;
use Teme\Contracts\Settings\SettingsRegistrar;

final class ManageApiServiceProvider extends ServiceProvider
{
    /** How long an app's token works before the app renews it. */
    private const string TOKEN = 'PT1H';

    /** How long an app may stay away and still renew it. */
    private const string AWAY = 'P90D';

    public function register(): void
    {
        // Passport's own addresses are never opened: Teme opens the few an app needs itself.
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
        Passport::tokensExpireIn(new DateInterval(self::TOKEN));
        Passport::refreshTokensExpireIn(new DateInterval(self::AWAY));

        // Read when a token is made or checked, never at every request.
        foreach ([AuthorizationServer::class, ResourceServer::class] as $server) {
            $this->app->beforeResolving($server, function (): void {
                $pair = $this->app->make(SigningKeys::class)->pair();
                config(['passport.private_key' => $pair['private'], 'passport.public_key' => $pair['public']]);
            });
        }
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistrar::class)->group(ManageApiSettings::group());

        Passport::authorizationView(fn (array $asked) => AppPermissionController::ask($asked, $this->app->make(ConnectedApps::class), $this->app->make('request')));
    }
}
