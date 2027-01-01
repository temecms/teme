<?php

/**
 * The code a counted view carries for its reader (issue 1056), so a counter
 * can tell one reader's second page from a second reader without knowing
 * who either is.
 *
 * It is made from the reader's address and browser under a random secret
 * that is new each day on the site's clock, kept only in the cache and gone
 * after that day. Neither the address nor the browser is kept, and once the
 * secret is gone nobody, this site included, can tell whose a code was or
 * which of another day's codes is the same reader's.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Beacon;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Settings\SettingsReader;

final readonly class VisitorCode
{
    /** Where the day's secret is kept, before the day. */
    private const string SECRET = 'teme.figures.visitor-secret:';

    public function __construct(private SettingsReader $settings) {}

    /**
     * The reader's code for the day of this moment, or null when their
     * address isn't known.
     */
    public function for(?string $ip, ?string $browser, CarbonImmutable $at): ?string
    {
        $network = self::network((string) $ip);

        if ($network === null) {
            return null;
        }

        $secret = $this->secret($at->setTimezone($this->settings->string('general', 'timezone')));

        return $secret === null ? null : substr(hash_hmac('sha256', $network."\0".$browser, $secret), 0, 32);
    }

    /**
     * The day's secret, made by the first view that needs it.
     */
    private function secret(CarbonImmutable $day): ?string
    {
        $key = self::SECRET.$day->toDateString();
        $kept = Cache::get($key);

        if (! is_string($kept)) {
            // add() keeps the first of two views that make one at once.
            Cache::add($key, bin2hex(random_bytes(32)), $day->endOfDay()->addMinute());
            $kept = Cache::get($key);
        }

        return is_string($kept) ? $kept : null;
    }

    /**
     * An IPv4 address, or the /64 of an IPv6 one, within which a reader's
     * device changes its address by itself; null for no address.
     */
    private static function network(string $ip): ?string
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        // An IPv4 address carried in IPv6 is that IPv4 address.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        return bin2hex(strlen($packed) === 16 ? substr($packed, 0, 8) : $packed);
    }
}
