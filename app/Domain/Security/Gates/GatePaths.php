<?php

/**
 * Which of the request gate's scopes a path belongs to, read as the router
 * and the web server might read it, and which paths no gate refuses.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Api\ApiPaths;

/**
 * The path is decoded once, as the router decodes it, its slashes collapsed,
 * any leading `/index.php` taken off and its dot segments resolved, and read
 * in lower case, so `//admin`, `/Admin`, `/%61dmin` and `/index.php/admin`
 * all belong to the admin. Only a path that needed no dot segment resolved is
 * one of the never-gated pages: the Plugins, Extensions and Updates pages,
 * so the site's owner can always switch a plugin off, and the health check.
 */
final class GatePaths
{
    /** Signing in, and the pages that lead to it. */
    public const array SIGN_IN = [
        '/admin/login', '/admin/logout', '/admin/two-factor-challenge', '/admin/forgot-password', '/admin/reset-password',
        '/admin/invitation', '/admin/setup', '/admin/passkeys', '/admin/webauthn',
        '/admin/user/confirm-password', '/admin/user/confirmed-password-status',
        '/admin/email/verify', '/admin/email/verification-notification',
        '/admin/account/two-factor', '/admin/user/confirmed-two-factor-authentication',
    ];

    /** Signing in by the start of a page's name: every two-factor page under the account's user. */
    public const array SIGN_IN_STARTS = ['/admin/user/two-factor-'];

    /** Never refused by any gate. */
    public const array NEVER = ['/admin/plugins', '/admin/extensions', '/admin/tools/updates', '/up'];

    /**
     * The path as the gate compares it: decoded, lower case, single slashes,
     * no `/index.php` before it and no dot segments; and whether it had dot
     * segments to resolve.
     *
     * The third is the path read the same way with its dot segments left
     * where they are, as a router that doesn't resolve them reads it.
     *
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function normalise(string $path): array
    {
        $path = strtolower(rawurldecode($path));
        $path = (string) preg_replace('#[/\\\\]+#', '/', '/'.$path);

        while (preg_match('#^/index\.php(?:/|$)#', $path) === 1) {
            $path = '/'.ltrim(substr($path, strlen('/index.php')), '/');
        }

        $segments = [];
        $dotted = false;

        foreach (explode('/', trim($path, '/')) as $segment) {
            if ($segment === '' || $segment === '.') {
                $dotted = $dotted || $segment === '.';

                continue;
            }

            if ($segment === '..') {
                $dotted = true;
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return ['/'.implode('/', $segments), $dotted, rtrim($path, '/') === '' ? '/' : rtrim($path, '/')];
    }

    /**
     * The scope of a path normalise() gave: `api`, `sign-in`, `admin` or `public`.
     */
    public static function scope(string $normal): string
    {
        if (ApiPaths::is($normal)) {
            return 'api';
        }

        if (self::under($normal, self::SIGN_IN) || array_any(self::SIGN_IN_STARTS, fn (string $start): bool => str_starts_with($normal, $start))) {
            return 'sign-in';
        }

        return self::under($normal, ['/admin']) ? 'admin' : 'public';
    }

    /**
     * Whether no gate refuses this path, as normalise() gave it.
     */
    public static function never(string $normal, bool $dotted): bool
    {
        return ! $dotted && self::under($normal, self::NEVER);
    }

    /**
     * Whether the path is one of the prefixes, or a path under one.
     *
     * @param  list<string>  $prefixes
     */
    public static function under(string $normal, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($normal === $prefix || str_starts_with($normal, rtrim($prefix, '/').'/')) {
                return true;
            }
        }

        return false;
    }
}
