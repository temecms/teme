<?php

/**
 * Every provider an account can be connected on now: the ones Teme has, then
 * those the enabled plugins declare in `contributes.accountProviders`. A
 * plugin's provider that takes a key Teme or an earlier plugin has is skipped.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;

readonly class AccountProviders
{
    /** Mastodon, the first provider Teme has. */
    public const string MASTODON = 'mastodon';

    public function __construct(private PluginRegistry $plugins) {}

    /**
     * Every provider by key.
     *
     * @return array<string, AccountProvider>
     */
    public function all(): array
    {
        $providers = [self::MASTODON => self::mastodon()];
        $enabled = PluginRecord::query()->where('state', PluginRecord::ENABLED)->pluck('code')->all();

        foreach ($this->plugins->all() as $found) {
            if (! $found->usable() || $found->manifest === null || ! in_array($found->code, $enabled, true)) {
                continue;
            }

            foreach (DeclaredAccountProviders::of($found->manifest) as $provider) {
                $providers[$provider->key] ??= $provider;
            }
        }

        return $providers;
    }

    /**
     * The provider with this key, or null when none is known.
     */
    public function find(string $key): ?AccountProvider
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Mastodon: the person names their own server, signs in there, and the
     * key does not expire.
     */
    public static function mastodon(): AccountProvider
    {
        return new AccountProvider(
            key: self::MASTODON,
            name: 'Mastodon',
            signIn: AccountProvider::OAUTH2,
            authorizeUrl: '/oauth/authorize',
            tokenUrl: '/oauth/token',
            scopes: ['read:accounts', 'write:statuses', 'write:media'],
            refresh: false,
            serverField: true,
            profileUrl: '/api/v1/accounts/verify_credentials',
            profileLabel: '{display_name}',
            profileHandle: '@{acct}@{server}',
            registration: AccountProvider::DYNAMIC,
            registrationUrl: '/api/v1/apps',
            registrationForm: true,
        );
    }
}
