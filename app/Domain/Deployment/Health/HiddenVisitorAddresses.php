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

    /** Begins a note of a proxy in front that hides them, not of TRUSTED_PROXIES. */
    private const string IN_FRONT = 'in-front:';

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
     * What they say when TRUSTED_PROXIES is right and the proxy in front of
     * Teme is what hides them.
     *
     * @since 5.0.0
     */
    public static function inFrontMessage(): string
    {
        return "Visitors' addresses are hidden: the proxy in front of Teme replaces each one with Cloudflare's. Set that proxy to trust Cloudflare's addresses. TRUSTED_PROXIES is right as it is.";
    }

    /**
     * Notes the request when it names a forwarded address (X-Forwarded-For or
     * CF-Connecting-IP) but comes from an address that looks like a proxy,
     * private, reserved or Cloudflare's, which Teme does not trust. A public
     * address sending the header is a visitor setting it, not a proxy, so it
     * is not noted. Noted too when the proxy is trusted and the reader's
     * address still comes out as one of Cloudflare's (issue 2066). Never
     * throws: a cache that can't be written is a note dropped.
     *
     * @since 1.20.1
     */
    public function note(Request $request): void
    {
        if (! $request->headers->has('X-Forwarded-For') && ! $request->headers->has('CF-Connecting-IP')) {
            return;
        }

        $remote = $request->server->get('REMOTE_ADDR');

        if (! is_string($remote) || ! $this->looksLikeProxy($remote)) {
            return;
        }

        $note = match (true) {
            ! IpUtils::checkIp($remote, Request::getTrustedProxies()) => $this->configured(),
            ! $this->standsForAnother($request) => null,
            // Cloudflare is trusted, so the proxy in front is what replaced the reader's address with it.
            IpUtils::checkIp((string) $request->ip(), Request::getTrustedProxies()) => self::IN_FRONT.$this->configured(),
            default => $this->configured(),
        };

        if ($note === null) {
            return;
        }

        try {
            // One made under another setting is written over: the setting was changed, and is wrong still (issue 1579).
            if (Cache::get(self::KEY) !== $note) {
                Cache::put(self::KEY, $note, self::KEEP_SECONDS);
            }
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
        return $this->words() !== null;
    }

    /**
     * What to do about the proxy seen hiding visitors' addresses under the
     * TRUSTED_PROXIES this site has now, or null when none was.
     *
     * @since 5.0.0
     */
    public function words(): ?string
    {
        try {
            return match (Cache::get(self::KEY)) {
                $this->configured() => self::message(),
                self::IN_FRONT.$this->configured() => self::inFrontMessage(),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether the address Teme took is Cloudflare's while Cloudflare names
     * another as the reader's own.
     */
    private function standsForAnother(Request $request): bool
    {
        $reader = $request->headers->get('CF-Connecting-IP');

        return is_string($reader)
            && filter_var($reader, FILTER_VALIDATE_IP) !== false
            && ! IpUtils::checkIp($reader, TrustedProxies::CLOUDFLARE)
            && IpUtils::checkIp((string) $request->ip(), TrustedProxies::CLOUDFLARE);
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
