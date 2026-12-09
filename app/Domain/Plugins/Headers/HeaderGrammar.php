<?php

/**
 * The security headers a plugin may ask core to add to every public page, the
 * values each may take, and which of two values is the stricter. A value that
 * is not in its header's grammar is never written; content-security-policy
 * is not here, as it stays core's (docs/guides/developers/plugins/page-headers.md).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Headers;

final class HeaderGrammar
{
    /**
     * Each allowed header and its values from the strictest to the loosest. The permissions policy
     * has no fixed list of values: it is checked by its own grammar (permissionsPolicy()).
     */
    private const array ORDER = [
        'x-frame-options' => ['deny', 'sameorigin'],
        'x-content-type-options' => ['nosniff'],
        'referrer-policy' => ['no-referrer', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin', 'origin', 'origin-when-cross-origin', 'no-referrer-when-downgrade', 'unsafe-url'],
        'cross-origin-opener-policy' => ['same-origin', 'same-origin-allow-popups', 'unsafe-none'],
        'cross-origin-resource-policy' => ['same-origin', 'same-site', 'cross-origin'],
        'permissions-policy' => [],
    ];

    /** The most features one permissions policy value may name. */
    private const int MOST_FEATURES = 40;

    /**
     * The header names a plugin may declare.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::ORDER);
    }

    /**
     * Whether this value is in the header's grammar.
     */
    public static function valid(string $name, string $value): bool
    {
        if (! isset(self::ORDER[$name])) {
            return false;
        }

        if ($name === 'permissions-policy') {
            return self::permissionsPolicy($value) !== null;
        }

        return in_array(strtolower($value), self::ORDER[$name], true);
    }

    /**
     * The value as it is written: a fixed-list value in its usual case, a
     * permissions policy with its features in order and its spaces tidied.
     * Null for a value outside the grammar.
     */
    public static function normal(string $name, string $value): ?string
    {
        if (! self::valid($name, $value)) {
            return null;
        }

        if ($name === 'permissions-policy') {
            $features = (array) self::permissionsPolicy($value);
            ksort($features);

            return implode(', ', array_map(fn (string $feature, string $allowed): string => $feature.'='.$allowed, array_keys($features), $features));
        }

        $value = strtolower($value);

        return $name === 'x-frame-options' ? strtoupper($value) : $value;
    }

    /**
     * The stricter of two values of one header, by the fixed order: a fixed-list header's earlier value;
     * a permissions policy takes, feature by feature, the allowance naming fewer origins, the first when equal.
     * A value outside the grammar is never chosen over one inside it.
     */
    public static function stricter(string $name, string $one, string $other): string
    {
        $first = self::valid($name, $one);
        $second = self::valid($name, $other);

        if (! $first || ! $second) {
            return $first ? $one : $other;
        }

        if ($name === 'permissions-policy') {
            $merged = (array) self::permissionsPolicy($one);

            foreach ((array) self::permissionsPolicy($other) as $feature => $allowed) {
                if (! isset($merged[$feature]) || self::size($allowed) < self::size($merged[$feature])) {
                    $merged[$feature] = $allowed;
                }
            }

            return (string) self::normal($name, implode(', ', array_map(fn (string $feature, string $allowed): string => $feature.'='.$allowed, array_keys($merged), $merged)));
        }

        $order = self::ORDER[$name];

        return array_search(strtolower($one), $order, true) <= array_search(strtolower($other), $order, true) ? $one : $other;
    }

    /**
     * The features of a permissions policy and each one's allowance, or null when the text is not one:
     * `feature=()`, `feature=*`, `feature=(self)` or `feature=(self "https://host")`, joined by commas.
     *
     * @return array<string, string>|null
     */
    private static function permissionsPolicy(string $value): ?array
    {
        $features = [];

        foreach (explode(',', $value) as $part) {
            if (preg_match('/^\s*([a-z][a-z0-9-]{0,40})\s*=\s*(\*|\((?:\s*(?:self|"https:\/\/[a-z0-9.*-]{1,253}"))*\s*\))\s*$/', $part, $found) !== 1) {
                return null;
            }

            $features[$found[1]] = str_replace(['( ', ' )'], ['(', ')'], (string) preg_replace('/\s+/', ' ', $found[2]));
        }

        return $features === [] || count($features) > self::MOST_FEATURES ? null : $features;
    }

    /** How many origins an allowance names: none for `()`, a lot for `*`. */
    private static function size(string $allowed): int
    {
        return $allowed === '*' ? PHP_INT_MAX : substr_count($allowed, 'self') + substr_count($allowed, '"');
    }
}
