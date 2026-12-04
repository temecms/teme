<?php

/**
 * The cookies a plugin's public route may set (issue 867): its own, named
 * with its code and an underscore, always secure and http-only; and the pass
 * through its request gate, from its declared pass route only, when its rule
 * set lets a pass through (issue 357).
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\PublicRoutes;

use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GatePass;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Cookie;
use Teme\Contracts\Routes\PublicCookie;
use Teme\Contracts\Routes\PublicResponse;

final class PublicCookies
{
    /** The longest value a plugin's cookie may hold. */
    public const int LONGEST_VALUE = 1024;

    /**
     * The plugin's cookie as it is sent, or null when its name, value, life
     * or same-site value is one a plugin may not set.
     */
    public static function make(string $code, PublicCookie $cookie): ?Cookie
    {
        if (preg_match('/^'.preg_quote($code, '/').'_[A-Za-z0-9_-]{1,64}$/D', $cookie->name) !== 1 || str_starts_with(strtolower($cookie->name), 'teme_')
            || strlen($cookie->value) > self::LONGEST_VALUE
            || $cookie->seconds < 0 || $cookie->seconds > PublicResponse::LONGEST_SECONDS
            || ! in_array($cookie->sameSite, PublicCookie::SAME_SITE, true)) {
            return null;
        }

        return Cookie::create($cookie->name, $cookie->value, $cookie->seconds === 0 ? 0 : Date::now()->getTimestamp() + $cookie->seconds, '/', null, true, true, false, $cookie->sameSite);
    }

    /**
     * The pass for $seconds, or null unless this route is its plugin's
     * declared pass route and its rule set lets a pass through. It is signed
     * for the plugin's pass generation and the host the visitor asked.
     */
    public static function pass(DeclaredRoute $route, int $seconds, string $host): ?Cookie
    {
        $set = GateFile::sets()[$route->owner] ?? null;

        if (! is_array($set) || ($set['passes'] ?? false) !== true || ($set['passRoute'] ?? null) !== $route->id || ! is_string($set['passPath'] ?? null)) {
            return null;
        }

        $seconds = max(1, min(PublicResponse::LONGEST_SECONDS, $seconds));
        $pass = GatePass::make($route->owner, $seconds, (int) ($set['passGeneration'] ?? 0), $host);

        return Cookie::create(GatePass::COOKIE.$route->owner, $pass, Date::now()->getTimestamp() + $seconds, '/', null, true, true, false, Cookie::SAMESITE_LAX);
    }
}
