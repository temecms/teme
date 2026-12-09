<?php

/**
 * Reads a plugin's GateRuleSet into the plain array Teme keeps in JSONB,
 * refuses one that is malformed or too wide, and turns a kept one into the
 * form the compiled gates file holds.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use InvalidArgumentException;
use Teme\Contracts\Security\GateRuleSet;

/**
 * Too wide: an IPv4 range wider than a /8 or an IPv6 one wider than a /32,
 * deny ranges that together cover more than a quarter of every IPv4 address
 * or more than 64 /32s of IPv6, more than 200 countries, a path rule for the
 * whole site, a browser rule shorter than three characters, or a rate below
 * GateRuleSet::LOWEST_RATE a minute.
 */
final class GateRuleSets
{
    /** The most countries a rule set may refuse. */
    public const int MOST_COUNTRIES = 200;

    /** The most browser words, and the most paths, a rule set may list. */
    public const int MOST_WORDS = 500;

    /** The highest rate a rule set may set, a minute. */
    public const int HIGHEST_RATE = 100_000;

    /** The most of every IPv4 address deny ranges may cover together: a quarter. */
    private const float MOST_V4 = 2 ** 30;

    /** The most of IPv6 deny ranges may cover together: 64 /32s, as IPv4's quarter is 64 /8s. */
    private const float MOST_V6 = 2 ** 102;

    /**
     * The rule set as Teme keeps it: its ranges in CIDR form, countries in
     * capitals, browser words and paths in lower case.
     *
     * @return array{scopes: list<string>, deny: list<string>, allow: list<string>, countries: list<string>, agents: list<string>, paths: list<string>, perMinute: int|null, message: string, status: int, passes: bool, passRoute: string|null, passGeneration: int, watchOnly: bool, passSignedIn: bool}
     *
     * @throws InvalidArgumentException with one plain sentence, when it is malformed or too wide
     */
    public static function read(GateRuleSet $rules): array
    {
        $scopes = array_values(array_unique(array_map(strval(...), $rules->scopes)));

        if ($scopes === [] || array_diff($scopes, GateRuleSet::SCOPES) !== []) {
            throw new InvalidArgumentException(__('A rule set applies to one or more of: :scopes.', ['scopes' => implode(', ', GateRuleSet::SCOPES)]));
        }

        if (count($rules->deny) + count($rules->allow) > GateRuleSet::MOST_RANGES) {
            throw new InvalidArgumentException(__('A rule set lists at most :most address ranges.', ['most' => number_format(GateRuleSet::MOST_RANGES)]));
        }

        $deny = self::ranges($rules->deny, true);
        $allow = self::ranges($rules->allow, false);
        $covered = AddressRanges::coverage(array_values($deny));

        if ($covered['v4'] > self::MOST_V4 || $covered['v6'] > self::MOST_V6) {
            throw new InvalidArgumentException(__('These rules are too wide: together they refuse too much of the internet.'));
        }

        $countries = array_values(array_unique(array_map(fn (mixed $country): string => strtoupper(trim((string) $country)), $rules->countries)));

        foreach ($countries as $country) {
            if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
                throw new InvalidArgumentException(__('A country is its two-letter code, such as FR.'));
            }
        }

        if (count($countries) > self::MOST_COUNTRIES) {
            throw new InvalidArgumentException(__('These rules are too wide: they refuse more than :most countries.', ['most' => self::MOST_COUNTRIES]));
        }

        $agents = self::words($rules->agents, 3, __('A browser rule is 3 to 200 characters.'));
        $paths = [];

        foreach (self::words($rules->paths, 1, __('A path rule is 1 to 200 characters.')) as $path) {
            [$normal] = GatePaths::normalise($path);

            if (! str_starts_with($path, '/') || $normal === '/') {
                throw new InvalidArgumentException(__('A path rule starts with / and names less than the whole site.'));
            }

            $paths[] = $normal;
        }

        if ($rules->perMinute !== null && ($rules->perMinute < GateRuleSet::LOWEST_RATE || $rules->perMinute > self::HIGHEST_RATE)) {
            throw new InvalidArgumentException(__('A rate is :lowest to :highest requests a minute.', ['lowest' => GateRuleSet::LOWEST_RATE, 'highest' => number_format(self::HIGHEST_RATE)]));
        }

        $message = trim($rules->message);

        if (mb_strlen($message) > GateRuleSet::LONGEST_MESSAGE || preg_match('/[\x00-\x1F\x7F<>]/u', $message) === 1) {
            throw new InvalidArgumentException(__('A refusal’s text is plain text of at most :most characters, on one line.', ['most' => GateRuleSet::LONGEST_MESSAGE]));
        }

        if (! in_array($rules->status, GateRuleSet::STATUSES, true)) {
            throw new InvalidArgumentException(__('A refusal answers 403 or 451.'));
        }

        if ($rules->passGeneration < 0) {
            throw new InvalidArgumentException(__('A pass generation is a whole number, 0 or more.'));
        }

        if ($rules->passes && $rules->passRoute === null) {
            throw new InvalidArgumentException(__('A rule set that lets a pass through names the route that grants it.'));
        }

        return [
            'scopes' => $scopes,
            'deny' => array_keys($deny),
            'allow' => array_keys($allow),
            'countries' => $countries,
            'agents' => $agents,
            'paths' => array_values(array_unique($paths)),
            'perMinute' => $rules->perMinute,
            'message' => $message,
            'status' => $rules->status,
            'passes' => $rules->passes,
            'passRoute' => $rules->passRoute,
            'passGeneration' => $rules->passGeneration,
            'watchOnly' => $rules->watchOnly,
            'passSignedIn' => $rules->passSignedIn,
        ];
    }

    /**
     * The contract's value for a kept rule set.
     *
     * @param  array<string, mixed>  $kept
     */
    public static function toContract(array $kept): GateRuleSet
    {
        $list = fn (string $key): array => array_values(array_map(strval(...), is_array($kept[$key] ?? null) ? $kept[$key] : []));

        return new GateRuleSet(
            scopes: $list('scopes'),
            deny: $list('deny'),
            allow: $list('allow'),
            countries: $list('countries'),
            agents: $list('agents'),
            paths: $list('paths'),
            perMinute: is_int($kept['perMinute'] ?? null) ? $kept['perMinute'] : null,
            message: is_string($kept['message'] ?? null) ? $kept['message'] : '',
            status: is_int($kept['status'] ?? null) ? $kept['status'] : 403,
            passes: ($kept['passes'] ?? false) === true,
            passRoute: is_string($kept['passRoute'] ?? null) ? $kept['passRoute'] : null,
            passGeneration: is_int($kept['passGeneration'] ?? null) ? $kept['passGeneration'] : 0,
            watchOnly: ($kept['watchOnly'] ?? false) === true,
            passSignedIn: ($kept['passSignedIn'] ?? true) === true,
        );
    }

    /**
     * A kept rule set as the compiled file holds it: scopes and countries as
     * keys, ranges packed, and the pass route by its id and the literal
     * start of its path, which only this plugin's own rules let through.
     *
     * @param  array<string, mixed>  $kept
     *
     * @return array{scopes: array<string, true>, deny4: string, deny6: string, allow4: string, allow6: string, countries: array<string, true>, agents: list<string>, paths: list<string>, perMinute: int|null, message: string, status: int, passes: bool, passRoute: string|null, passPath: string|null, passGeneration: int, watchOnly: bool, passSignedIn: bool}
     */
    public static function compile(array $kept, ?string $passPath): array
    {
        $parsed = fn (string $key): array => array_values(array_map(fn (mixed $range): array => AddressRanges::parse((string) $range), is_array($kept[$key] ?? null) ? $kept[$key] : []));
        $deny = AddressRanges::pack($parsed('deny'));
        $allow = AddressRanges::pack($parsed('allow'));
        $strings = fn (string $key): array => array_values(array_map(strval(...), is_array($kept[$key] ?? null) ? $kept[$key] : []));

        return [
            'scopes' => array_fill_keys($strings('scopes'), true),
            'deny4' => $deny['v4'],
            'deny6' => $deny['v6'],
            'allow4' => $allow['v4'],
            'allow6' => $allow['v6'],
            'countries' => array_fill_keys($strings('countries'), true),
            'agents' => $strings('agents'),
            'paths' => $strings('paths'),
            'perMinute' => is_int($kept['perMinute'] ?? null) ? $kept['perMinute'] : null,
            'message' => is_string($kept['message'] ?? null) ? $kept['message'] : '',
            'status' => is_int($kept['status'] ?? null) ? $kept['status'] : 403,
            'passes' => ($kept['passes'] ?? false) === true,
            'passRoute' => is_string($kept['passRoute'] ?? null) ? $kept['passRoute'] : null,
            'passPath' => $passPath,
            'passGeneration' => is_int($kept['passGeneration'] ?? null) ? $kept['passGeneration'] : 0,
            'watchOnly' => ($kept['watchOnly'] ?? false) === true,
            'passSignedIn' => ($kept['passSignedIn'] ?? true) === true,
        ];
    }

    /**
     * Each range read, by its CIDR form; a deny range wider than the widest
     * a rule may name refused.
     *
     * @param  list<string>  $ranges
     *
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    private static function ranges(array $ranges, bool $denied): array
    {
        $read = [];

        foreach ($ranges as $range) {
            try {
                $parsed = AddressRanges::parse((string) $range);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException(__('“:range” is not an address or a range such as 203.0.113.0/24.', ['range' => mb_substr((string) $range, 0, 60)]));
            }

            [$first, , $prefix] = $parsed;
            $four = strlen($first) === 4;

            if ($denied && $prefix < ($four ? AddressRanges::WIDEST_V4 : AddressRanges::WIDEST_V6)) {
                throw new InvalidArgumentException(__('These rules are too wide: a range refuses at most a /:v4 of IPv4 or a /:v6 of IPv6.', ['v4' => AddressRanges::WIDEST_V4, 'v6' => AddressRanges::WIDEST_V6]));
            }

            $read[(string) inet_ntop($first).'/'.$prefix] = $parsed;
        }

        return $read;
    }

    /**
     * The words, trimmed, in lower case and once each.
     *
     * @param  list<string>  $words
     *
     * @return list<string>
     */
    private static function words(array $words, int $shortest, string $refusal): array
    {
        if (count($words) > self::MOST_WORDS) {
            throw new InvalidArgumentException(__('A rule set lists at most :most browser words, and :most paths.', ['most' => self::MOST_WORDS]));
        }

        $read = [];

        foreach ($words as $word) {
            $word = mb_strtolower(trim((string) $word));

            if (mb_strlen($word) < $shortest || mb_strlen($word) > 200) {
                throw new InvalidArgumentException($refusal);
            }

            $read[] = $word;
        }

        return array_values(array_unique($read));
    }
}
