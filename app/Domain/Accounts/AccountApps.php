<?php

/**
 * Finds the app Teme signs in with on a provider: the one the site owner kept
 * under App keys, or the one Teme registered on the person's server. It only
 * reads.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\AccountAppKey;
use App\Domain\Accounts\Models\AccountAppRegistration;

final readonly class AccountApps
{
    /**
     * The app on this provider and server, or null when there is none yet.
     *
     * @return array<string, string>|null client_id and, when it has one, client_secret
     */
    public function find(AccountProvider $provider, ?string $server): ?array
    {
        if ($provider->registersItself()) {
            $row = AccountAppRegistration::query()->where('provider', $provider->key)->where('server', (string) $server)->first();
        } else {
            $row = AccountAppKey::query()->find($provider->key);
        }

        if ($row === null || $row->client_id === '') {
            return null;
        }

        return array_filter(['client_id' => $row->client_id, 'client_secret' => $row->client_secret], fn (string $value): bool => $value !== '');
    }
}
