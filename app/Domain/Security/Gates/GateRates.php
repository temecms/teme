<?php

/**
 * Counts one address's requests a minute for a rule set's rate, with no
 * query: in a cache store whose driver is redis, otherwise in APCu when the
 * server has it. A site with neither counts nothing, and a counter that
 * fails lets the request through (issue 357).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * A rate counts an IPv4 address alone and an IPv6 address by its /64, since
 * one IPv6 visitor is usually given a whole /64. APCu counts per server, so
 * N servers each let an address ask the rate.
 */
final class GateRates
{
    /**
     * Counts this request, and answers whether the address has now asked
     * more than $perMinute times this minute; false when there is no fast
     * counter, or it fails.
     */
    public static function over(string $plugin, string $address, int $perMinute): bool
    {
        $counter = self::counter();

        if ($counter === null) {
            return false;
        }

        $who = strlen($address) === 16 ? substr($address, 0, 8) : $address;
        $key = 'teme-gate:'.$plugin.':'.bin2hex($who).':'.intdiv(Date::now()->getTimestamp(), 60);

        try {
            if ($counter === 'apcu') {
                apcu_add($key, 0, 120);
                $count = apcu_inc($key);
            } else {
                $store = Cache::store($counter);
                $store->add($key, 0, 120);
                $count = $store->increment($key);
            }
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }

        return is_int($count) && $count > $perMinute;
    }

    /**
     * Where rates are counted: the cache store named for them, or the default
     * one, when its driver is redis, so every server counts together; else
     * `apcu`, which counts on this server alone; null when the site has
     * neither.
     */
    public static function counter(): ?string
    {
        $store = config('teme.gates.rate_store');
        $store = is_string($store) && $store !== '' ? $store : (string) config('cache.default');

        if (config('cache.stores.'.$store.'.driver') === 'redis') {
            return $store;
        }

        return config('teme.gates.apcu', true) !== false && function_exists('apcu_enabled') && apcu_enabled() ? 'apcu' : null;
    }
}
