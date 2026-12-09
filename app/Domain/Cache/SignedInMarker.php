<?php

/**
 * The `teme_auth` marker a signed-in browser carries (I-262): set at every
 * sign-in, cleared at sign-out. Its presence alone sends a reader past the
 * page cache and the prerendering, and has core's script ask who is
 * reading; nothing reads a session to know it. Its value is signed with the
 * site's key (`<person>.<ends>.<signature>`, bound to the person, when it
 * ends and the host), so the request gate, which runs before any session,
 * can trust it: a forged, altered or ended marker passes nothing.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie as CookieJar;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Cookie;

final class SignedInMarker
{
    public const string COOKIE = 'teme_auth';

    /** The longest a marker may last from now, in seconds: the longest a remembered sign-in does. */
    public const int LONGEST_SECONDS = 31 * 86_400;

    public static function present(Request $request): bool
    {
        return $request->cookies->has(self::COOKIE);
    }

    /**
     * A marker's value for the person, ending $seconds from now, for this host.
     */
    public static function make(int|string $personId, int $seconds, string $host): string
    {
        $ends = Date::now()->getTimestamp() + $seconds;

        return $personId.'.'.$ends.'.'.self::signature((string) $personId, $ends, $host);
    }

    /**
     * Whether the request carries a marker this site signed for this host,
     * for a person, and not yet ended; never while the site has no key. A
     * check of the cookie's own value alone: no session and no query.
     */
    public static function valid(Request $request): bool
    {
        $marker = $request->cookies->get(self::COOKIE);
        $parts = is_string($marker) ? explode('.', $marker) : [];

        if ((string) config('app.key') === '' || count($parts) !== 3 || ! ctype_digit($parts[0]) || strlen($parts[0]) > 18
            || ! ctype_digit($parts[1]) || strlen($parts[1]) > 12) {
            return false;
        }

        $ends = (int) $parts[1];
        $now = Date::now()->getTimestamp();

        return $ends > $now && $ends - $now <= self::LONGEST_SECONDS
            && hash_equals(self::signature($parts[0], $ends, $request->getHost()), $parts[2]);
    }

    /**
     * The marker set at sign-in, kept until the browser closes or the
     * person signs out. Readable by scripts (I-465): core's script on a
     * public page asks /_teme/session only in a browser that carries it. It
     * holds nothing to steal; only its presence is read, by the server and
     * the script alike; the gate alone checks the signature.
     */
    public static function cookie(int|string $personId, int $seconds, string $host): Cookie
    {
        return CookieJar::make(name: self::COOKIE, value: self::make($personId, $seconds, $host), minutes: 0, httpOnly: false, sameSite: 'lax');
    }

    /**
     * The marker's removal, sent at sign-out.
     */
    public static function expired(): Cookie
    {
        return CookieJar::forget(self::COOKIE);
    }

    private static function signature(string $personId, int $ends, string $host): string
    {
        $key = (string) config('app.key');

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'teme-auth|'.$personId.'|'.$ends.'|'.strtolower($host), $key, true)), '+/', '-_'), '=');
    }
}
