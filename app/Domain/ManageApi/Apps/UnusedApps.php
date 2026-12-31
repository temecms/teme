<?php

/**
 * Forgets what connecting leaves behind (issue 1880): codes and tokens past
 * their end, and apps nobody allowed. Any program may register itself, as the
 * standard asks, so one that nobody allows within a week goes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Apps;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class UnusedApps
{
    /** The days an app that nobody allowed is kept. */
    public const int DAYS = 7;

    /**
     * How many apps were forgotten.
     */
    public function forget(): int
    {
        $now = Date::now();
        $over = fn (Builder $query): Builder => $query->where('revoked', true)->orWhere('expires_at', '<', $now);

        DB::table('oauth_auth_codes')->where($over)->delete();
        DB::table('oauth_refresh_tokens')->where($over)->delete();
        // One with a refresh token left stays: that is how the app renews it.
        DB::table('oauth_access_tokens')->where($over)
            ->whereNotExists(fn (Builder $query) => $query->from('oauth_refresh_tokens')->whereColumn('oauth_refresh_tokens.access_token_id', 'oauth_access_tokens.id'))
            ->delete();

        return DB::table('oauth_clients')->where('created_at', '<', $now->subDays(self::DAYS))
            ->whereNotExists(fn (Builder $query) => $query->from('api_keys')->whereColumn('api_keys.app_id', 'oauth_clients.id')->whereNull('revoked_at'))
            ->delete();
    }
}
