<?php

/**
 * Checks one request against the compiled rule sets, with no query and no
 * plugin code: the address after the trusted proxies, the country from the
 * header the operator names when a trusted proxy sent it, the browser, the
 * path and its scope, a pass, and the rate.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Nothing is refused when TEME_GATES is `off`, from a loopback address or one
 * TEME_GATE_ALLOW lists, on a page no gate refuses, or on a plugin's pass
 * route. Otherwise each rule set whose scopes hold the request's is read in
 * turn: an allowed address, or a pass the set lets through, passes it; a
 * denied address, country, browser or path is refused with the set's status;
 * and an address over the set's rate with 429.
 */
final readonly class RequestGate
{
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

        if ($address === null || self::alwaysPasses($address)) {
            return null;
        }

        $raw = $request->getPathInfo();
        [$path, $dotted] = GatePaths::normalise($raw);

        if (GatePaths::never($path, $dotted)) {
            return null;
        }

        $scope = GatePaths::scope($path);
        $country = self::country($request);
        $agent = strtolower((string) $request->userAgent());
        $family = strlen($address) === 4 ? '4' : '6';

        foreach ($sets as $code => $set) {
            // A plugin's pass route is past its own rules only, never another plugin's.
            if (! isset($set['scopes'][$scope]) || (is_string($set['passPath'] ?? null) && GatePaths::under($path, [$set['passPath']]))) {
                continue;
            }

            if (AddressRanges::has($address, (string) $set['allow'.$family])
                || ($set['passes'] === true && GatePass::holds($request, (string) $code, (int) ($set['passGeneration'] ?? 0)))) {
                continue;
            }

            if (self::refused($set, $address, $family, $country, $agent, $path)) {
                return new GateRefusal((string) $code, (int) $set['status'], (string) $set['message'], $scope);
            }

            if (is_int($set['perMinute']) && GateRates::over((string) $code, $address, $set['perMinute'])) {
                return new GateRefusal((string) $code, 429, (string) $set['message'], $scope);
            }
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
     * it: loopback, or one TEME_GATE_ALLOW lists.
     */
    public static function alwaysPasses(string $address): bool
    {
        if ((strlen($address) === 4 && $address[0] === "\x7F") || $address === str_repeat("\0", 15)."\x01") {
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
     * The visitor's country, two capitals, from the header the operator
     * names (TEME_GATE_COUNTRY_HEADER), and only when a trusted proxy sent
     * the request; otherwise null, and no country rule applies.
     */
    public static function country(Request $request): ?string
    {
        $header = config('teme.gates.country_header');

        if (! is_string($header) || $header === '' || ! $request->isFromTrustedProxy()) {
            return null;
        }

        $country = strtoupper(trim((string) $request->headers->get($header)));

        return preg_match('/^[A-Z]{2}$/D', $country) === 1 ? $country : null;
    }
}
