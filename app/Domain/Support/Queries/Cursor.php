<?php

/**
 * Keyset paging positions (I-140): the sort values of the last row shown,
 * encoded so a URL can carry them. A cursor that does not decode to the
 * expected number of values is ignored, so a tampered URL shows page one.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support\Queries;

final class Cursor
{
    /**
     * The URL-safe cursor for a page that ends at a row with these sort values.
     *
     * @param  list<scalar|null>  $values
     */
    public static function encode(array $values): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($values)), '+/', '-_'), '=');
    }

    /**
     * The values in a cursor, or null if there is none or it is malformed.
     *
     * @return list<scalar|null>|null
     */
    public static function decode(?string $cursor, int $expected): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $values = $json === false ? null : json_decode($json, true);

        if (! is_array($values) || ! array_is_list($values) || count($values) !== $expected) {
            return null;
        }

        foreach ($values as $value) {
            // PostgreSQL holds no NUL, so no row gave a value with one.
            if ((! is_scalar($value) && $value !== null) || (is_string($value) && str_contains($value, "\0"))) {
                return null;
            }
        }

        /** @var list<scalar|null> $values */
        return $values;
    }

    /**
     * The values in a cursor whose first is a moment as PostgreSQL writes
     * one, or null if there is none or it holds anything else, which the
     * database would refuse with an error (issue 63).
     *
     * @return list<scalar|null>|null
     *
     * @since 3.3.6
     */
    public static function moment(?string $cursor, int $expected): ?array
    {
        $values = self::decode($cursor, $expected);
        $at = $values[0] ?? null;

        if (! is_string($at) || preg_match('/^(\d{4})-(\d{2})-(\d{2}) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d{1,6})?([+-](0\d|1[0-4])(:[0-5]\d)?)?$/D', $at, $part) !== 1 || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return $values;
    }
}
