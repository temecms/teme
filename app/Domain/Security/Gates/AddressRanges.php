<?php

/**
 * Address ranges as the request gate keeps them: read from `203.0.113.0/24`
 * or `2001:db8::/32`, merged, and packed into one string a family, sorted, so
 * a check is a binary search over bytes OPcache keeps in shared memory.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use InvalidArgumentException;

final class AddressRanges
{
    /** The widest IPv4 range a rule set may list: a /8. */
    public const int WIDEST_V4 = 8;

    /** The widest IPv6 range a rule set may list: a /32. */
    public const int WIDEST_V6 = 32;

    /**
     * One range, as its first and last address in network order, 4 bytes
     * each for IPv4 and 16 for IPv6, and its prefix length.
     *
     * @return array{0: string, 1: string, 2: int}
     *
     * @throws InvalidArgumentException when it is not an address or a CIDR range
     */
    public static function parse(string $range): array
    {
        $range = trim($range);
        $prefix = null;

        if (str_contains($range, '/')) {
            [$range, $bits] = explode('/', $range, 2);

            if (! ctype_digit($bits)) {
                throw new InvalidArgumentException('Not a range.');
            }

            $prefix = (int) $bits;
        }

        $bytes = self::bytes($range) ?? throw new InvalidArgumentException('Not an address.');
        $length = strlen($bytes) * 8;
        $prefix ??= $length;

        if ($prefix > $length) {
            throw new InvalidArgumentException('Not a range.');
        }

        $first = '';
        $last = '';

        foreach (str_split($bytes) as $index => $byte) {
            $kept = max(0, min(8, $prefix - $index * 8));
            $mask = $kept === 0 ? 0 : (0xFF << (8 - $kept)) & 0xFF;
            $first .= chr(ord($byte) & $mask);
            $last .= chr((ord($byte) & $mask) | (~$mask & 0xFF));
        }

        return [$first, $last, $prefix];
    }

    /**
     * An address in network order, 4 bytes for IPv4 and 16 for IPv6, an
     * IPv4 address mapped into IPv6 read as IPv4; null when it is none.
     */
    public static function bytes(string $address): ?string
    {
        $packed = @inet_pton(trim($address, " \t[]"));

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF")) {
            return substr($packed, 12);
        }

        return $packed;
    }

    /**
     * The ranges merged and packed, one string a family: each range its first
     * and last address, sorted, none overlapping.
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $ranges
     *
     * @return array{v4: string, v6: string}
     */
    public static function pack(array $ranges): array
    {
        $families = ['v4' => [], 'v6' => []];

        foreach ($ranges as [$first, $last]) {
            $families[strlen($first) === 4 ? 'v4' : 'v6'][] = [$first, $last];
        }

        $packed = [];

        foreach ($families as $family => $list) {
            usort($list, fn (array $a, array $b): int => strcmp($a[0], $b[0]));
            $merged = [];

            foreach ($list as [$first, $last]) {
                $top = count($merged) - 1;

                if ($top >= 0 && strcmp($first, self::next($merged[$top][1])) <= 0) {
                    if (strcmp($last, $merged[$top][1]) > 0) {
                        $merged[$top][1] = $last;
                    }

                    continue;
                }

                $merged[] = [$first, $last];
            }

            $packed[$family] = implode('', array_map(fn (array $range): string => $range[0].$range[1], $merged));
        }

        return ['v4' => $packed['v4'], 'v6' => $packed['v6']];
    }

    /**
     * Whether the address, as bytes(), is inside one of the packed ranges of
     * its family.
     */
    public static function has(string $address, string $packed): bool
    {
        $width = strlen($address);

        if ($packed === '' || ($width !== 4 && $width !== 16)) {
            return false;
        }

        $record = $width * 2;
        $low = 0;
        $high = intdiv(strlen($packed), $record) - 1;

        // The last range whose first address is at or below this one.
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;

            if (strcmp(substr($packed, $middle * $record, $width), $address) <= 0) {
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $high >= 0 && strcmp($address, substr($packed, $high * $record + $width, $width)) <= 0;
    }

    /**
     * How many addresses the ranges cover, a family, as a float: wide enough
     * to compare against a quarter of every IPv4 address or 64 /32s of IPv6.
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $ranges
     *
     * @return array{v4: float, v6: float}
     */
    public static function coverage(array $ranges): array
    {
        $covered = ['v4' => 0.0, 'v6' => 0.0];

        foreach ($ranges as [$first, , $prefix]) {
            $four = strlen($first) === 4;
            $covered[$four ? 'v4' : 'v6'] += 2 ** (($four ? 32 : 128) - $prefix);
        }

        return $covered;
    }

    /**
     * The address after this one, or the same one at the top of its family,
     * so ranges that touch merge into one.
     */
    private static function next(string $address): string
    {
        $bytes = array_map(ord(...), str_split($address));

        for ($index = count($bytes) - 1; $index >= 0; $index--) {
            if ($bytes[$index] < 0xFF) {
                $bytes[$index]++;

                return implode('', array_map(chr(...), $bytes));
            }

            $bytes[$index] = 0;
        }

        return $address;
    }
}
