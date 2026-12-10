<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountProvider;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\Models\AccountAppKey;
use App\Domain\Accounts\Models\AccountAppRegistration;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\PluginRegistry;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Makes every host resolve to a public address, so the outbound checks run
 * and nothing leaves the machine.
 */
function resolveHostsPublicly(): void
{
    app()->bind(HostResolver::class, fn (): HostResolver => new class implements HostResolver
    {
        public function addresses(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
}

/**
 * Keeps the app for a provider: for Mastodon, the registration Teme made on
 * a server; for another, the keys the site owner kept.
 */
function setAppKeys(string $provider = 'mastodon', string $id = 'client-id', string $secret = 'client-secret', string $server = 'mastodon.social'): void
{
    if ($provider === 'mastodon') {
        AccountAppRegistration::query()->updateOrCreate(['provider' => $provider, 'server' => $server], ['client_id' => $id, 'client_secret' => $secret, 'registered_at' => Date::now()]);

        return;
    }

    AccountAppKey::query()->updateOrCreate(['provider' => $provider], ['client_id' => $id, 'client_secret' => $secret]);
}

/**
 * Makes a working Mastodon account with keys.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeAccount(array $attributes = []): ConnectedAccount
{
    $account = new ConnectedAccount([
        'provider' => 'mastodon',
        'label' => 'Garden City Ledger',
        'handle' => '@gardencityledger@mastodon.social',
        'server' => 'mastodon.social',
        'token' => 'access-1',
        'refresh_token' => null,
        'expires_at' => null,
        'state' => ConnectedAccount::CONNECTED,
        'connected_at' => Date::now(),
        ...$attributes,
    ]);
    $account->save();

    return $account;
}

/**
 * What the session was waiting for, as AccountAuthorizations::take() returns it.
 *
 * @return array{state: string, provider: string, server: string|null, verifier: string|null, reconnect: string|null, at: int}
 */
function pendingSignIn(?string $reconnect = null, string $state = 'state-abc'): array
{
    return ['state' => $state, 'provider' => 'mastodon', 'server' => 'mastodon.social', 'verifier' => null, 'reconnect' => $reconnect, 'at' => time()];
}

/**
 * Pretends to be Mastodon: the token exchange and the profile.
 */
function fakeMastodon(string $acct = 'gardencityledger', string $token = 'access-new', int $tokenStatus = 200): void
{
    // A fresh factory, so an earlier fake's answers don't win.
    Http::swap(new Factory);
    Http::fake([
        'https://mastodon.social/oauth/token' => Http::response($tokenStatus === 200 ? ['access_token' => $token, 'token_type' => 'Bearer'] : ['error' => 'invalid_grant'], $tokenStatus),
        'https://mastodon.social/api/v1/accounts/verify_credentials' => Http::response(['acct' => $acct, 'display_name' => Str::title('garden city ledger')], 200),
    ]);
}

/**
 * Makes example-social, a provider whose app keys the site owner keeps, the
 * only provider known.
 */
function useKeysProvider(): void
{
    app()->instance(AccountProviders::class, new readonly class(app(PluginRegistry::class)) extends AccountProviders
    {
        public function all(): array
        {
            return ['example-social' => new AccountProvider('example-social', 'Example Social', 'oauth2', 'https://social.example/oauth/authorize', 'https://social.example/oauth/token', ['post'], apiBase: 'https://social.example')];
        }
    });
}
