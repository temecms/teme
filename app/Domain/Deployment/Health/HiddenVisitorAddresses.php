<?php

/**
 * Remembers that a request came through a proxy Teme doesn't trust, with a
 * forwarded address it therefore ignored, so every visitor looks like the
 * proxy (issue 994). A day's note in the cache, which is disposable: the next
 * such request writes it again, and it counts only while TRUSTED_PROXIES is
 * what it was when it was written.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health;

use App\Domain\Support\Security\TrustedProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

final readonly class HiddenVisitorAddresses
{
    private const string KEY = 'deployment.hidden-visitor-addresses';

    private const int KEEP_SECONDS = 86400;

    /**
     * What Status and the first-run page say while it is the case.
     *
     * @since 1.20.1
     */
    public static function message(): string
    {
        return "Visitors' addresses are hidden behind a proxy. Add TRUSTED_PROXIES=private,cloudflare in your host's environment (on Dokploy: the service's Environment tab), then redeploy.";
    }

    /**
     * Notes the request when it names a forwarded address (X-Forwarded-For or
     * CF-Connecting-IP) but comes from an address that looks like a proxy,
     * private, reserved or Cloudflare's, which Teme does not trust. A public
     * address sending the header is a visitor setting it, not a proxy, so it
     * is not noted. Never throws: a cache that can't be written is a note
     * dropped.
     *
     * @since 1.20.1
     */
    public function note(Request $request): void
    {
        if (! $request->headers->has('X-Forwarded-For') && ! $request->headers->has('CF-Connecting-IP')) {
            return;
        }

        $remote = $request->server->get('REMOTE_ADDR');

        if (! is_string($remote) || ! $this->looksLikeProxy($remote) || IpUtils::checkIp($remote, Request::getTrustedProxies())) {
            return;
        }

        try {
            Cache::add(self::KEY, $this->configured(), self::KEEP_SECONDS);
        } catch (Throwable) {
            // Dropped: the next such request says it again.
        }
    }

    /**
     * Whether a proxy was seen hiding visitors' addresses under the
     * TRUSTED_PROXIES this site has now.
     *
     * @since 1.20.1
     */
    public function seen(): bool
    {
        try {
            return Cache::get(self::KEY) === $this->configured();
        } catch (Throwable) {
            return false;
        }
    }

    private function looksLikeProxy(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        return IpUtils::checkIp($address, TrustedProxies::CLOUDFLARE);
    }

    /**
     * TRUSTED_PROXIES as written, so a note made under another setting is void.
     */
    private function configured(): string
    {
        $configured = config('app.trusted_proxies');

        return is_string($configured) ? 'set:'.$configured : 'unset';
    }
}
