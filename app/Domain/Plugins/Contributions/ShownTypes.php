<?php

/**
 * The content types an editor panel or a list column of a plugin shows on
 * now (issue 1768): those it names, or every type for `["*"]`, and of those
 * only the ones chosen in the plugin's settings when `typesFrom` names a
 * content type setting. Nothing chosen there shows it on none.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Contributions;

use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\CoreTypes;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final readonly class ShownTypes
{
    /** The type a plugin names to be shown on every content type. */
    public const string EVERY = '*';

    public function __construct(
        private ContentTypeRegistry $types,
        private SettingsReader $settings,
    ) {}

    /**
     * @param  list<string>  $named  the declared types
     * @param  string|null  $from  the plugin's setting that chooses among them, or null for none
     *
     * @return list<string>
     */
    public function of(string $code, array $named, ?string $from): array
    {
        $types = $named === [self::EVERY] ? array_values(array_diff($this->types->keys(), [CoreTypes::REGION])) : $named;

        return $from === null ? $types : array_values(array_intersect($types, $this->chosen($code, $from)));
    }

    /**
     * Why `types` and `typesFrom` name types wrongly beside each other, or
     * nothing: `*` stands alone, and the setting is one of the plugin's own.
     *
     * @param  array<array-key, mixed>  $entry  the panel or column
     * @param  array<array-key, mixed>  $contributes
     * @param  string  $what  what the entry is, as a sentence opens, such as "An editor panel"
     *
     * @return list<string>
     */
    public static function errors(array $entry, array $contributes, string $what): array
    {
        $errors = [];
        $types = $entry['types'] ?? null;

        if (is_array($types) && in_array(self::EVERY, $types, true) && $types !== [self::EVERY]) {
            $errors[] = __(':what names every content type with "*" alone.', ['what' => $what]);
        }

        if (array_key_exists('typesFrom', $entry)) {
            $key = $entry['typesFrom'];
            $settings = is_array($contributes['settings'] ?? null) ? $contributes['settings'] : [];

            if (! is_string($key) || ! array_any($settings, fn (mixed $setting): bool => is_array($setting) && ($setting['key'] ?? null) === $key && ($setting['type'] ?? null) === 'type')) {
                $errors[] = __(':what’s typesFrom names ":key", which isn’t one of the plugin’s content type settings.', ['what' => $what, 'key' => is_scalar($key) ? (string) $key : '']);
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function chosen(string $code, string $setting): array
    {
        try {
            $value = $this->settings->get("plugin.{$code}", $setting);
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(is_array($value) ? $value : [$value], fn (mixed $type): bool => is_string($type) && $type !== ''));
    }
}
