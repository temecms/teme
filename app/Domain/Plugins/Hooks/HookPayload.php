<?php

/**
 * What a plugin's declared hook carries, as plain values: its public
 * properties, cleaned to scalars, lists and maps, for the plugins that hear
 * every plugin's announcements.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Hooks;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Teme\Contracts\Hooks\Hook;

final class HookPayload
{
    /** Nested objects and arrays are followed this deep, and no deeper. */
    private const int DEPTH = 4;

    /**
     * The hook's public values by name. An object becomes its own public
     * values, a date its ISO 8601 text, an enum its value; anything else
     * (a closure, a resource) is left out.
     *
     * @return array<string, mixed>
     */
    public static function of(Hook $hook): array
    {
        return self::map(get_object_vars($hook), self::DEPTH);
    }

    /**
     * @param  array<array-key, mixed>  $values
     *
     * @return array<array-key, mixed>
     */
    private static function map(array $values, int $depth): array
    {
        $plain = [];

        foreach ($values as $key => $value) {
            $clean = self::value($value, $depth);

            if ($clean !== self::LEFT_OUT) {
                $plain[$key] = $clean;
            }
        }

        return $plain;
    }

    private const string LEFT_OUT = "\0left-out";

    private static function value(mixed $value, int $depth): mixed
    {
        return match (true) {
            $value === null, is_scalar($value) => $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            $depth <= 0 => self::LEFT_OUT,
            is_array($value) => self::map($value, $depth - 1),
            is_object($value) && ! $value instanceof Closure => self::map(get_object_vars($value), $depth - 1),
            default => self::LEFT_OUT,
        };
    }
}
