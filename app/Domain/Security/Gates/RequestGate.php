<?php

/**
 * Checks one request against the compiled rule sets, with no query and no
 * plugin code: the address after the trusted proxies, the country from
 * Cloudflare's CF-IPCountry header when Cloudflare's own addresses sent it,
 * the browser, the path and its scope, a pass, and the rate.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Cache\SignedInMarker;
use App\Domain\Support\Security\TrustedProxies;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Nothing is refused when TEME_GATES is `off`, from a loopback address or one
 * TEME_GATE_ALLOW lists, or on a page no gate refuses. On a plugin's pass
 * route, that plugin's own rule set is skipped and every other still applies.
 * Otherwise each rule set whose scopes hold the request's is read in turn: an allowed address, a pass the set lets through, or a
 * valid signed-in marker (except in the sign-in scope) passes it; a
 * denied address, country, browser or path is refused with the set's status;
 * and an address over the set's rate with 429. A watch-only set refuses
 * nothing: what it would have refused is kept on the request, under WATCHED,
 * for the middleware to count.
 */
final readonly class RequestGate
{
    /** The request attribute holding the refusals watch-only rule sets matched, as a list of GateRefusal. */
    public const string WATCHED = 'teme.gate.watched';

    /**
     * The refusal for this request, or null when it may go on.
     */
    public function refusal(Request $request): ?GateRefusal
    {
        if (! self::on()) {
            return null;
        }

        $sets = GateFile::sets();

        if ($sets === []) {
            return null;
        }

        $address = AddressRanges::bytes((string) $request->ip());

        if ($address === null || self::alwaysPasses($address, AddressRanges::bytes((string) $request->server->get('REMOTE_ADDR')))) {
            return null;
        }

        [$path, $dotted, $unresolved] = GatePaths::normalise($request->getPathInfo());

        if (GatePaths::never($path, $dotted)) {
            return null;
        }

        // With dot segments, the path read as given too, as a router that keeps them reads it.
        $paths = $dotted ? array_values(array_unique([$path, $unresolved])) : [$path];
        $scopes = array_map(GatePaths::scope(...), $paths);
        $scope = $scopes[0];
        $country = self::country($request);
        $agent = strtolower((string) $request->userAgent());
        $family = strlen($address) === 4 ? '4' : '6';
        // Read at most once, and only when a set could pass it; never in the sign-in scope.
        $signedIn = null;
        $signingIn = in_array('sign-in', $scopes, true);

        foreach ($sets as $code => $set) {
            $covered = array_values(array_filter($scopes, fn (string $each): bool => isset($set['scopes'][$each])));

            // A plugin's pass route is past its own rules only, never another plugin's, and only when every reading of the path is.
            if ($covered === [] || (is_string($set['passPath'] ?? null) && array_all($paths, fn (string $each): bool => GatePaths::under($each, [$set['passPath']])))) {
                continue;
            }

            if (AddressRanges::has($address, (string) $set['allow'.$family])
                || ($set['passes'] === true && GatePass::holds($request, (string) $code, (int) ($set['passGeneration'] ?? 0)))) {
                continue;
            }

            // A signed-in person passes, as a marker only this site could sign says; a file written before this key reads as passing.
            if (! $signingIn && ($set['passSignedIn'] ?? true) === true && ($signedIn ??= SignedInMarker::valid($request))) {
                continue;
            }

            $hit = null;

            foreach ($paths as $each) {
                if (self::refused($set, $address, $family, $country, $agent, $each)) {
                    $hit = new GateRefusal((string) $code, (int) $set['status'], (string) $set['message'], $covered[0]);

                    break;
                }
            }

            if ($hit === null && is_int($set['perMinute']) && GateRates::over((string) $code, $address, $set['perMinute'])) {
                $hit = new GateRefusal((string) $code, 429, (string) $set['message'], $covered[0]);
            }

            if ($hit === null) {
                continue;
            }

            if (($set['watchOnly'] ?? false) !== true) {
                return $hit;
            }

            $request->attributes->set(self::WATCHED, [...(array) $request->attributes->get(self::WATCHED, []), $hit]);
        }

        return null;
    }

    /**
     * Whether the rule set, rate aside, refuses this address, country,
     * browser and path: what refusal() reads, and what PublishGateRules
     * reads for the address publishing it.
     *
     * @param  array<string, mixed>  $set  as the gates file holds it
     */
    public static function refused(array $set, string $address, string $family, ?string $country, string $agent, string $path): bool
    {
        if (AddressRanges::has($address, (string) $set['deny'.$family])) {
            return true;
        }

        if ($country !== null && isset($set['countries'][$country])) {
            return true;
        }

        foreach ($set['agents'] as $word) {
            if (str_contains($agent, (string) $word)) {
                return true;
            }
        }

        return GatePaths::under($path, $set['paths']);
    }

    /**
     * Whether gates are on at all: TEME_GATES=off switches every one off.
     */
    public static function on(): bool
    {
        return config('teme.gates.enabled') === true;
    }

    /**
     * Whether no gate refuses this address, as AddressRanges::bytes() gave
     * it: one TEME_GATE_ALLOW lists, or loopback, when the connection, if
     * given, is from loopback too, so a forwarded chain can't claim it.
     */
    public static function alwaysPasses(string $address, ?string $connection = null): bool
    {
        if (self::loopback($address) && ($connection === null || self::loopback($connection))) {
            return true;
        }

        foreach ((array) config('teme.gates.allow') as $allowed) {
            try {
                [$first, $last] = AddressRanges::parse((string) $allowed);
            } catch (InvalidArgumentException) {
                continue;
            }

            if (strlen($first) === strlen($address) && strcmp($first, $address) <= 0 && strcmp($address, $last) <= 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the address, as AddressRanges::bytes() gave it, is loopback.
     */
    private static function loopback(string $address): bool
    {
        return (strlen($address) === 4 && $address[0] === "\x7F") || $address === str_repeat("\0", 15)."\x01";
    }

    /**
     * The visitor's country, two capitals, from Cloudflare's CF-IPCountry
     * header, believed only when Cloudflare sent the request: the connection
     * comes from one of its addresses, or a hop of the forwarded chain the
     * site's trusted proxies vouch for is one. Otherwise null, and no country
     * rule applies.
     */
    public static function country(Request $request): ?string
    {
        if (! self::fromCloudflare($request)) {
            return null;
        }

        $country = strtoupper(trim((string) $request->headers->get('CF-IPCountry')));

        return preg_match('/^[A-Z]{2}$/D', $country) === 1 ? $country : null;
    }

    /**
     * Whether Cloudflare sent the request, as country() reads it: walks the
     * X-Forwarded-For chain from the connection back, through the proxies
     * the site trusts, stopping at the first hop it doesn't.
     */
    private static function fromCloudflare(Request $request): bool
    {
        $remote = (string) $request->server->get('REMOTE_ADDR');

        if (IpUtils::checkIp($remote, TrustedProxies::CLOUDFLARE)) {
            return true;
        }

        // Trusting every proxy is kept as the word REMOTE_ADDR.
        $trusted = array_map(fn (string $proxy): string => $proxy === 'REMOTE_ADDR' ? $remote : $proxy, Request::getTrustedProxies());

        if ($trusted === [] || ! IpUtils::checkIp($remote, $trusted)) {
            return false;
        }

        $hops = array_reverse(array_map(trim(...), explode(',', (string) $request->headers->get('X-Forwarded-For'))));

        foreach ($hops as $hop) {
            if ($hop === '' || filter_var($hop, FILTER_VALIDATE_IP) === false) {
                return false;
            }

            if (IpUtils::checkIp($hop, TrustedProxies::CLOUDFLARE)) {
                return true;
            }

            if (! IpUtils::checkIp($hop, $trusted)) {
                return false;
            }
        }

        return false;
    }
}
