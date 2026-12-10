<?php

/**
 * Finishes a sign-in: checks the state and its age, trades the code for keys
 * through the outbound checks, and asks who signed in. It runs before an
 * Operation's transaction opens, because it waits for another service, and it
 * writes nothing.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class AccountSignIn
{
    public function __construct(private AccountProviders $providers, private AccountClient $client, private AccountApps $apps) {}

    /**
     * The keys and the account's name for a callback that checks out.
     *
     * @param  array{state: string, provider: string, server: string|null, verifier: string|null, reconnect: string|null, at: int}|null  $pending  what the session was waiting for
     *
     * @throws ValidationException when nothing was pending, the state is wrong or old, or the service refuses
     */
    public function complete(?array $pending, ?string $state, #[SensitiveParameter] ?string $code, string $redirectUri): AccountExchange
    {
        if ($pending === null || $state === null || $state === '' || ! hash_equals($pending['state'], $state) || time() - $pending['at'] > AccountAuthorizations::LIFETIME) {
            throw ValidationException::withMessages(['state' => __('That sign-in didn’t start here, or took too long. Start again.')]);
        }

        if ($code === null || $code === '') {
            throw ValidationException::withMessages(['code' => __('The service sent nothing to connect with. Start again.')]);
        }

        $provider = $this->providers->find($pending['provider']) ?? throw ValidationException::withMessages(['provider' => __('Teme doesn’t know that network.')]);
        $app = $this->apps->find($provider, $pending['server']);

        if ($app === null) {
            throw ValidationException::withMessages(['provider' => $provider->registersItself()
                ? __('Teme has no app on :server. Start again.', ['server' => (string) $pending['server']])
                : __('Set the app keys for :provider first.', ['provider' => $provider->name])]);
        }

        try {
            $exchange = $this->client->exchangeCode($provider, $pending['server'], $code, $redirectUri, $app, $pending['verifier']);
            $who = $this->client->identity($provider, $pending['server'], $exchange->token);
        } catch (AccountRefusedByService $refusal) {
            // A server that doesn't know the app: the caller forgets the registration, so the next connect makes a new one.
            if ($refusal->unknownApp && $provider->registersItself()) {
                throw ValidationException::withMessages(['app' => __(':provider on :server didn’t know Teme’s app. Connect again and Teme will register it afresh.', ['provider' => $provider->name, 'server' => (string) $pending['server']])]);
            }

            throw ValidationException::withMessages(['code' => $refusal->getMessage()]);
        }

        return new AccountExchange($exchange->token, $exchange->refreshToken, $exchange->expiresAt, $who['label'], $who['handle']);
    }
}
