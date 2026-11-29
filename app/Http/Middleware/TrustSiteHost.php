<?php

/**
 * Lets a request name the site's own host, APP_URL's, and no other
 * (I-380), so a forged Host header builds no link and fills no cache. A
 * health check made inside the container, whose connection comes from the
 * container itself, may also name localhost. The /up path alone also answers
 * a request addressed to an IP address, because a host's health check calls a
 * container by its IP (issue 839).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;

final class TrustSiteHost extends TrustHosts
{
    /** The connection's address when a check runs inside the container. */
    private const array LOOPBACK = ['127.0.0.1', '::1'];

    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, $next): mixed
    {
        // Symfony keeps the list for the whole process: this request's alone.
        Request::setTrustedHosts($this->shouldSpecifyTrustedHosts() ? $this->hostsFor($request) : []);

        try {
            return $next($request);
        } finally {
            // Clear the list once the request is answered, so no later
            // request or code inherits it.
            Request::setTrustedHosts([]);
        }
    }

    /**
     * The host patterns this request may name: APP_URL's, the loopback names
     * when its connection comes from the container itself, and for /up alone,
     * the request's own Host when it is a valid IP address.
     *
     * @return list<string>
     */
    public function hostsFor(Request $request): array
    {
        $patterns = [];
        $site = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($site !== '') {
            $patterns[] = '^'.preg_quote($site).'$';
        }

        if (in_array($request->server->get('REMOTE_ADDR'), self::LOOPBACK, true)) {
            array_push($patterns, '^localhost$', '^127\.0\.0\.1$', '^\[::1\]$');
        }

        // The router matches the path with its trailing slashes cut, so this does too.
        if (rtrim($request->getPathInfo(), '/') === '/up') {
            $address = $this->addressNamed($request);

            if ($address !== null) {
                $patterns[] = '^'.preg_quote($address).'$';
            }
        }

        return $patterns;
    }

    /**
     * The IP address the request's Host header names, an IPv6 one in its
     * brackets, or null when the header names anything else.
     */
    private function addressNamed(Request $request): ?string
    {
        $host = strtolower((string) $request->headers->get('host'));

        if (preg_match('/^(?<address>\[[0-9a-f:.]+\]|[0-9.]+)(?::\d+)?$/', $host, $found) !== 1) {
            return null;
        }

        $address = $found['address'];
        $bare = trim($address, '[]');
        $bracketed = str_starts_with($address, '[');

        return filter_var($bare, FILTER_VALIDATE_IP, $bracketed ? FILTER_FLAG_IPV6 : FILTER_FLAG_IPV4) !== false ? $address : null;
    }
}
