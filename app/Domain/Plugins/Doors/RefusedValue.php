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
use App\Domain\Plugins\Seo\SeoDeclarations;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;

final readonly class RefusedValue
{
    /**
     * The refusal a plugin catches. A value is named as the plugin gave it:
     * `slug`, `title`, `body`, `credits`, `private`, `own`, or a field by its
     * handle, never by the key core keeps it under.
     *
     * @param  string  $code  the plugin's code, whose own values are `own`
     */
    public static function of(ValidationException $failure, string $code = ''): WriteRefused
    {
        foreach ($failure->errors() as $key => $sentences) {
            foreach ((array) $sentences as $sentence) {
                if (is_string($sentence) && $sentence !== '') {
                    return new WriteRefused($sentence, previous: $failure, key: self::named((string) $key, $code), reason: $sentence);
                }
            }
        }

        return new WriteRefused(__('The change was refused.'), previous: $failure);
    }

    private static function named(string $key, string $code): string
    {
        // The field check names a field by its key alone, other checks after `fields.`.
        $name = str_starts_with($key, 'fields.') ? substr($key, strlen('fields.')) : $key;
        $first = explode('.', $name)[0];

        if ($code !== '' && $first === SeoDeclarations::fieldsKey($code)) {
            return 'own';
        }

        foreach (app(FieldRegistry::class)->all() as $field) {
            if ($first === $field->key) {
                return 'fields.'.$field->handle.substr($name, strlen($field->key));
            }
        }

        return match ($first) {
            'document' => 'body',
            'people' => 'credits',
            'visibility' => 'private',
            default => $key,
        };
    }
}
