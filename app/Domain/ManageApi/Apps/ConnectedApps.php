<?php

/**
 * Apps that connected by signing in (issue 1880): who one of their tokens
 * is, as ApiKeys says it for a token made by hand, and what the permission
 * page needs to know of an app that asks.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Apps;

use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ApiKeys;
use App\Domain\ManageApi\Models\ApiKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ConnectedApps
{
    public function __construct(private ApiKeys $keys) {}

    /**
     * The caller the request's token signs in as, noting the connection's
     * use; null for a token that is unknown, revoked or past its end, for an
     * app that was stopped, and for one whose person is suspended.
     */
    public function signIn(ServerRequestInterface $request): ?ApiCaller
    {
        try {
            $token = app(ResourceServer::class)->validateAuthenticatedRequest($request);
        } catch (OAuthServerException) {
            return null;
        }

        $connection = $this->connection((string) $token->getAttribute('oauth_client_id'), (string) $token->getAttribute('oauth_user_id'));

        if ($connection === null || ! $connection->isLive() || ! DB::table('users')->where('id', $connection->user_id)->whereNull('suspended_at')->exists()) {
            return null;
        }

        $this->keys->touch($connection);

        return ApiCaller::of($connection);
    }

    /**
     * What this app may do for this person, or null when they haven't allowed it.
     */
    public function connection(string $appId, string $personId): ?ApiKey
    {
        return Str::isUuid($appId) && ctype_digit($personId)
            ? ApiKey::query()->where('app_id', $appId)->where('user_id', $personId)->whereNull('revoked_at')->first()
            : null;
    }

    /**
     * The name an app gave itself, fit to show: one line of up to 60
     * characters, with nothing that hides or turns the words around it.
     */
    public static function nameOf(Client $app): string
    {
        $name = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', (string) $app->name));

        return $name === '' ? __('An app') : Str::limit($name, 60, '…');
    }
}
