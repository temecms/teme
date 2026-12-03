<?php

/**
 * The pass a security plugin's pass route grants a visitor: signed with the
 * site's key, naming the plugin and when it ends, carried in the
 * `teme_pass_<code>` cookie or the `X-Teme-Pass` header, and checked by Teme
 * alone, with no query.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

final class GatePass
{
    /** The cookie's name before the plugin's code. */
    public const string COOKIE = 'teme_pass_';

    /** The header an API client carries a pass in, and the answer that grants one names it in. */
    public const string HEADER = 'X-Teme-Pass';

    /**
     * A pass for the plugin, ending $seconds from now: `<code>.<ends>.<signature>`.
     */
    public static function make(string $code, int $seconds): string
    {
        $ends = Date::now()->getTimestamp() + $seconds;

        return $code.'.'.$ends.'.'.self::signature($code, $ends);
    }

    /**
     * Whether the request carries a pass for this plugin, signed by this site
     * and not yet ended.
     */
    public static function holds(Request $request, string $code): bool
    {
        foreach ([$request->cookies->get(self::COOKIE.$code), $request->headers->get(self::HEADER)] as $pass) {
            if (is_string($pass) && self::valid($pass, $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether $pass is this plugin's, signed by this site, and not yet ended.
     */
    public static function valid(string $pass, string $code): bool
    {
        $parts = explode('.', $pass);

        if (count($parts) !== 3 || $parts[0] !== $code || ! ctype_digit($parts[1])) {
            return false;
        }

        $ends = (int) $parts[1];

        return $ends > Date::now()->getTimestamp() && hash_equals(self::signature($code, $ends), $parts[2]);
    }

    private static function signature(string $code, int $ends): string
    {
        $key = (string) config('app.key');

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'teme-pass|'.$code.'|'.$ends, $key, true)), '+/', '-_'), '=');
    }
}
