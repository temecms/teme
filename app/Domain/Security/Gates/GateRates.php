<?php

/**
 * Counts one address's requests a minute for a rule set's rate, with no
 * query: in APCu when the server has it, otherwise in the cache store the
 * configuration names (teme.gates.rate_store), which on the database store
 * costs one query a counted request.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

final class GateRates
{
    /**
     * Counts this request, and answers whether the address has now asked
     * more than $perMinute times this minute.
     */
    public static function over(string $plugin, string $address, int $perMinute): bool
    {
        $key = 'teme-gate:'.$plugin.':'.bin2hex($address).':'.intdiv(Date::now()->getTimestamp(), 60);

        if (function_exists('apcu_enabled') && apcu_enabled()) {
            apcu_add($key, 0, 120);
            $count = apcu_inc($key);
        } else {
            $store = Cache::store(self::store());
            $store->add($key, 0, 120);
            $count = $store->increment($key);
        }

        return is_int($count) && $count > $perMinute;
    }

    private static function store(): ?string
    {
        $store = config('teme.gates.rate_store');

        return is_string($store) && $store !== '' ? $store : null;
    }
}
