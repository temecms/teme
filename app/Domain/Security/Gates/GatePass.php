<?php

/**
 * The pass a security plugin's pass route grants a visitor: signed with the
 * site's key, naming the plugin and when it ends, carried in the
 * `teme_pass_<code>` cookie or the `X-Teme-Pass` header, and checked by Teme
 * alone, with no query.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Teme\Contracts\Routes\PublicResponse;

final class GatePass
{
    /** The cookie's name before the plugin's code. */
    public const string COOKIE = 'teme_pass_';

    /** The header an API client carries a pass in, and the answer that grants one names it in. */
    public const string HEADER = 'X-Teme-Pass';

    /**
     * A pass for the plugin, ending $seconds from now: `<code>.<ends>.<signature>`.
     * The signature covers the plugin's pass generation and the site's host
     * too, so raising the generation voids it, and a copy of the site that
     * shares its key doesn't honour it.
     */
    public static function make(string $code, int $seconds, int $generation, string $host): string
    {
        $ends = Date::now()->getTimestamp() + $seconds;

        return $code.'.'.$ends.'.'.self::signature($code, $ends, $generation, $host);
    }

    /**
     * Whether the request carries a pass for this plugin of this generation,
     * signed by this site and not yet ended.
     */
    public static function holds(Request $request, string $code, int $generation): bool
    {
        foreach ([$request->cookies->get(self::COOKIE.$code), $request->headers->get(self::HEADER)] as $pass) {
            if (is_string($pass) && self::valid($pass, $code, $generation, $request->getHost())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether $pass is this plugin's, of this generation, signed by this site
     * for this host, not yet ended, and ending within the longest a pass lasts;
     * never while the site has no key.
     */
    public static function valid(string $pass, string $code, int $generation, string $host): bool
    {
        $parts = explode('.', $pass);

        if ((string) config('app.key') === '' || count($parts) !== 3 || $parts[0] !== $code || ! ctype_digit($parts[1]) || strlen($parts[1]) > 12) {
            return false;
        }

        $ends = (int) $parts[1];
        $now = Date::now()->getTimestamp();

        return $ends > $now && $ends - $now <= PublicResponse::LONGEST_SECONDS
            && hash_equals(self::signature($code, $ends, $generation, $host), $parts[2]);
    }

    private static function signature(string $code, int $ends, int $generation, string $host): string
    {
        $key = (string) config('app.key');

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'teme-pass|'.$code.'|'.$ends.'|'.$generation.'|'.strtolower($host), $key, true)), '+/', '-_'), '=');
    }
}
