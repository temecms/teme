<?php

/**
 * Starts signing in on a provider: checks the server and the site's app,
 * keeps what the callback must check (the state, the proof key, which account
 * is being reconnected) in the person's own session, and returns the address
 * of the service's sign-in page. It writes no table.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Plugins\HostPattern;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;

final readonly class AccountAuthorizations
{
    /** Where the pending sign-in is kept in the session. */
    public const string SESSION_KEY = 'accounts.pending';

    /** How long a person has to come back from the service, in seconds. */
    public const int LIFETIME = 600;

    public function __construct(private AccountProviders $providers, private AccountApps $apps) {}

    /**
     * Returns where to send the person, after keeping what the callback checks.
     *
     * @param  string|null  $reconnect  the account being signed in again, or null for a new one
     *
     * @throws ValidationException when the provider or server isn't usable, or the site's app isn't set
     */
    public function begin(Session $session, string $provider, ?string $server, ?string $reconnect, string $redirectUri): string
    {
        $declared = $this->providers->find($provider) ?? throw ValidationException::withMessages(['provider' => __('Teme doesn’t know that network.')]);
        $server = $declared->serverField ? self::cleanServer($server) : null;
        $app = $this->apps->find($declared, $server);

        if ($app === null) {
            throw ValidationException::withMessages(['provider' => $declared->registersItself()
                ? __('Teme has no app on :server yet. Start again.', ['server' => (string) $server])
                : __('Set the app keys for :provider first.', ['provider' => $declared->name])]);
        }

        $state = bin2hex(random_bytes(20));
        $verifier = $declared->usesPkce() ? rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=') : null;

        $session->put(self::SESSION_KEY, [
            'state' => $state,
            'provider' => $provider,
            'server' => $server,
            'verifier' => $verifier,
            'reconnect' => $reconnect,
            'at' => time(),
        ]);

        $query = [
            'response_type' => 'code',
            'client_id' => $app['client_id'],
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', $declared->scopes),
            'state' => $state,
        ];

        if ($verifier !== null) {
            $query['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $query['code_challenge_method'] = 'S256';
        }

        return $declared->authorizeFor($server).'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * What this session is waiting for, taken out so it is used once; null when nothing is.
     *
     * @return array{state: string, provider: string, server: string|null, verifier: string|null, reconnect: string|null, at: int}|null
     */
    public function take(Session $session): ?array
    {
        $pending = $session->pull(self::SESSION_KEY);

        if (! is_array($pending) || ! is_string($pending['state'] ?? null) || ! is_string($pending['provider'] ?? null) || ! is_int($pending['at'] ?? null)) {
            return null;
        }

        return [
            'state' => $pending['state'],
            'provider' => $pending['provider'],
            'server' => is_string($pending['server'] ?? null) ? $pending['server'] : null,
            'verifier' => is_string($pending['verifier'] ?? null) ? $pending['verifier'] : null,
            'reconnect' => is_string($pending['reconnect'] ?? null) ? $pending['reconnect'] : null,
            'at' => $pending['at'],
        ];
    }

    /**
     * Where an account to sign in again belongs: its provider and server.
     *
     * @return array{provider: string, server: string|null}
     *
     * @throws ValidationException when there is no such account
     */
    public function accountToSignInAgain(string $id): array
    {
        $account = ConnectedAccount::query()->find($id, ['id', 'provider', 'server'])
            ?? throw ValidationException::withMessages(['account' => __('This account no longer exists.')]);

        return ['provider' => $account->provider, 'server' => $account->server];
    }

    /**
     * The server as a bare lower-case host name.
     *
     * @throws ValidationException when it isn't one
     */
    public static function cleanServer(?string $server): string
    {
        $clean = strtolower(trim((string) $server));
        $clean = preg_replace('~^https://~', '', $clean) ?? $clean;
        $clean = rtrim($clean, '/');

        if (preg_match(HostPattern::PATTERN, $clean) !== 1 || str_starts_with($clean, '*.')) {
            throw ValidationException::withMessages(['server' => __('Write the server’s name, such as mastodon.social.')]);
        }

        return $clean;
    }
}
