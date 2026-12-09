<?php

/**
 * Finishes a sign-in: checks the state and its age, trades the code for keys
 * through the outbound checks, and asks who signed in. It runs before an
 * Operation's transaction opens, because it waits for another service, and it
 * writes nothing.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\AccountAppKey;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class AccountSignIn
{
    public function __construct(private AccountProviders $providers, private AccountClient $client) {}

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
        $key = AccountAppKey::query()->find($provider->key);

        if ($key === null) {
            throw ValidationException::withMessages(['provider' => __('Set the app keys for :provider first.', ['provider' => $provider->name])]);
        }

        try {
            $exchange = $this->client->exchangeCode($provider, $pending['server'], $code, $redirectUri, self::app($key), $pending['verifier']);
            $who = $this->client->identity($provider, $pending['server'], $exchange->token);
        } catch (AccountRefusedByService $refusal) {
            throw ValidationException::withMessages(['code' => $refusal->getMessage()]);
        }

        return new AccountExchange($exchange->token, $exchange->refreshToken, $exchange->expiresAt, $who['label'], $who['handle']);
    }

    /**
     * The site's own app as the token request sends it.
     *
     * @return array<string, string>
     */
    public static function app(AccountAppKey $key): array
    {
        return array_filter(['client_id' => $key->client_id, 'client_secret' => $key->client_secret], fn (string $value): bool => $value !== '');
    }
}
