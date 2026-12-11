<?php

/**
 * Reads an export file's post meta as the companion's extension route sends
 * it (docs/specs/companion-extension-route.md): only the keys asked for,
 * serialized values decoded, and a value that holds a PHP object sent as
 * null and named under `objects`. Nothing is unserialized with a class.
 *
 * @package Teme
 * @since   1.24.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\File;

final class PluginMeta
{
    private const int MAX_DEPTH = 32;

    /** Why a value was sent as null: it held a PHP object, or couldn't be read safely (an enum, too deep, damaged). */
    private const string OBJECT = 'object';

    private const string UNREADABLE = 'unreadable';

    /**
     * Returns the keys asked for that the post's meta holds, each with its
     * values decoded, and the keys among them whose values held an object.
     *
     * @param  array<string, mixed>  $stored  the post's raw meta, by key
     * @param  list<string>  $asked
     *
     * @return array{meta: array<string, list<mixed>>, objects: list<string>, unreadable: list<string>}
     */
    public static function read(array $stored, array $asked): array
    {
        $meta = [];
        $objects = [];
        $unreadable = [];

        foreach ($asked as $key) {
            if (! is_array($stored[$key] ?? null)) {
                continue;
            }

            foreach ($stored[$key] as $value) {
                [$decoded, $why] = self::decode(is_string($value) ? $value : null);
                $meta[$key][] = $decoded;

                if ($why === self::OBJECT && ! in_array($key, $objects, true)) {
                    $objects[] = $key;
                }

                if ($why === self::UNREADABLE && ! in_array($key, $unreadable, true)) {
                    $unreadable[] = $key;
                }
            }
        }

        return ['meta' => $meta, 'objects' => $objects, 'unreadable' => $unreadable];
    }

    /**
     * A stored value as WordPress's maybe_unserialize() reads it, and whether
     * it has to be sent as null: a PHP object, an enum, a value nested deeper
     * than the limit, or one that looks serialized and is damaged. Nothing
     * serialized is ever kept as text.
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function decode(?string $stored): array
    {
        if ($stored === null) {
            return [null, null];
        }

        $text = trim($stored);

        if (preg_match('/^(?:N;|b:[01];|i:-?\d+;|d:[-+0-9.eE]+;|d:(?:NAN|INF|-INF);|s:\d+:".*";|[aOCE]:\d+:.*[;}])$/s', $text) !== 1) {
            return [$stored, null];
        }

        if (str_starts_with($text, 'E:')) {
            return [null, self::UNREADABLE];
        }

        $value = @unserialize($text, ['allowed_classes' => false, 'max_depth' => self::MAX_DEPTH]);

        if ($value === false && $text !== 'b:0;') {
            return [null, self::UNREADABLE];
        }

        $object = is_object($value);

        if (is_array($value)) {
            array_walk_recursive($value, function (mixed $part) use (&$object): void {
                $object = $object || is_object($part);
            });
        }

        return $object ? [null, self::OBJECT] : [$value, null];
    }
}
