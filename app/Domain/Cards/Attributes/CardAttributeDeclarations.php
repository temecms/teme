<?php

/**
 * What a plugin's manifest says about settings it adds to core cards,
 * `contributes.cardAttributes`: the checks that refuse a badly formed list,
 * and the entries as the consent records them (issue 472).
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Attributes;

use App\Domain\Plugins\Manifest;

final class CardAttributeDeclarations
{
    /** The cards a plugin may add a setting to. Marks are not attributes, so the prose is out. */
    public const array CARDS = ['image', 'gallery', 'video', 'embed'];

    /** The kinds of setting a plugin may declare. */
    public const array TYPES = ['boolean', 'text', 'select'];

    /** A setting's key. */
    public const string KEY = '/^[a-z][a-z0-9_-]{1,31}$/D';

    /** At most this many settings per plugin. */
    public const int MOST = 12;

    /** The longest a text setting's value may be, in characters. */
    public const int TEXT = 200;

    /** At most this many options on a select. */
    public const int MOST_OPTIONS = 20;

    /** A select option's value. */
    public const string OPTION = '/^[a-z0-9][a-z0-9_-]{0,39}$/D';

    /**
     * The sentences that refuse a `cardAttributes` list, none when it is well formed.
     *
     * @return list<string>
     */
    public static function errors(mixed $entries): array
    {
        if (! is_array($entries) || ! array_is_list($entries) || $entries === []) {
            return [__('cardAttributes must be a list of at least one setting.')];
        }

        $errors = [];

        if (count($entries) > self::MOST) {
            $errors[] = __('A plugin can add at most :most card settings.', ['most' => self::MOST]);
        }

        $seen = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                $errors[] = __('Each card setting must be an object.');

                continue;
            }

            foreach (array_keys($entry) as $name) {
                if (! in_array($name, ['card', 'key', 'type', 'label', 'default', 'options'], true)) {
                    $errors[] = __('A card setting can’t have :key.', ['key' => (string) $name]);
                }
            }

            $card = $entry['card'] ?? null;
            $key = is_string($entry['key'] ?? null) ? $entry['key'] : '';
            $type = $entry['type'] ?? null;

            if (! is_string($card) || ! in_array($card, self::CARDS, true)) {
                $errors[] = __('A card setting’s card must be image, gallery, video or embed.');
            }

            if (preg_match(self::KEY, $key) !== 1) {
                $errors[] = __('A card setting’s key must be 2 to 32 lower-case letters, digits, hyphens and underscores, starting with a letter.');
            } elseif (in_array(($card ?? '').':'.$key, $seen, true)) {
                $errors[] = __('Two settings of one card can’t share the key :key.', ['key' => $key]);
            }

            $seen[] = (is_string($card) ? $card : '').':'.$key;

            if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
                $errors[] = __('A card setting’s type must be boolean, text or select.');
            }

            $label = is_string($entry['label'] ?? null) ? trim($entry['label']) : '';

            if ($label === '' || mb_strlen($label) > 60) {
                $errors[] = __('A card setting’s label must be 1 to 60 characters.');
            }

            $options = $entry['options'] ?? null;

            if ($type === 'select') {
                $values = [];

                if (! is_array($options) || ! array_is_list($options) || count($options) < 2 || count($options) > self::MOST_OPTIONS) {
                    $errors[] = __('A select card setting needs 2 to 20 options.');
                } else {
                    foreach ($options as $option) {
                        if (! is_array($option) || ! is_string($option['value'] ?? null) || preg_match(self::OPTION, $option['value']) !== 1 || ! is_string($option['label'] ?? null) || trim($option['label']) === '' || mb_strlen($option['label']) > 40) {
                            $errors[] = __('Each option needs a lower-case value and a label of 1 to 40 characters.');

                            break;
                        }

                        $values[] = $option['value'];
                    }
                }

                if (array_key_exists('default', $entry) && $entry['default'] !== null && ! in_array($entry['default'], $values, true)) {
                    $errors[] = __('A select card setting’s default must be one of its options.');
                }
            } elseif ($options !== null) {
                $errors[] = __('Only a select card setting has options.');
            }

            if (array_key_exists('default', $entry) && $entry['default'] !== null) {
                if ($type === 'boolean' && ! is_bool($entry['default'])) {
                    $errors[] = __('A boolean card setting’s default must be true or false.');
                } elseif ($type === 'text' && (! is_string($entry['default']) || mb_strlen($entry['default']) > self::TEXT)) {
                    $errors[] = __('A text card setting’s default must be text of at most :most characters.', ['most' => self::TEXT]);
                }
            }
        }

        return $errors;
    }

    /**
     * The settings a manifest declares, as the consent records them; what isn't
     * well formed is left out, the validator having refused it first.
     *
     * @return list<array{card: string, key: string, type: string, label: string, default: mixed, options: list<array{value: string, label: string}>}>
     */
    public static function declared(Manifest $manifest): array
    {
        $entries = $manifest->contributes()['cardAttributes'] ?? null;
        $declared = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['card'] ?? null) || ! is_string($entry['key'] ?? null) || ! is_string($entry['type'] ?? null) || ! is_string($entry['label'] ?? null)) {
                continue;
            }

            $options = [];

            foreach (is_array($entry['options'] ?? null) ? $entry['options'] : [] as $option) {
                if (is_array($option) && is_string($option['value'] ?? null) && is_string($option['label'] ?? null)) {
                    $options[] = ['value' => $option['value'], 'label' => $option['label']];
                }
            }

            $declared[] = [
                'card' => $entry['card'],
                'key' => $entry['key'],
                'type' => $entry['type'],
                'label' => $entry['label'],
                'default' => $entry['default'] ?? ($entry['type'] === 'boolean' ? false : null),
                'options' => $options,
            ];
        }

        return $declared;
    }
}
