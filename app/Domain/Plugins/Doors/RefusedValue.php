<?php

/**
 * An Operation's refusal of a value, as a plugin is told of it (issue 1298):
 * its first sentence, and which value it is about.
 *
 * @package Teme
 * @since   2.7.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Fields\FieldRegistry;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;

final readonly class RefusedValue
{
    /**
     * The refusal a plugin catches. A field is named by its handle, as the
     * plugin gave it, never by the key core keeps it under.
     */
    public static function of(ValidationException $failure): WriteRefused
    {
        foreach ($failure->errors() as $key => $sentences) {
            foreach ((array) $sentences as $sentence) {
                if (is_string($sentence) && $sentence !== '') {
                    return new WriteRefused($sentence, previous: $failure, key: self::named((string) $key), reason: $sentence);
                }
            }
        }

        return new WriteRefused(__('The change was refused.'), previous: $failure);
    }

    private static function named(string $key): string
    {
        // The field check names a field by its key alone, other checks after `fields.`.
        $name = str_starts_with($key, 'fields.') ? substr($key, strlen('fields.')) : $key;

        foreach (app(FieldRegistry::class)->all() as $field) {
            if ($name === $field->key || str_starts_with($name, $field->key.'.')) {
                return 'fields.'.$field->handle.substr($name, strlen($field->key));
            }
        }

        return $key;
    }
}
