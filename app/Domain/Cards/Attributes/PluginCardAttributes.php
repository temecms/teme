<?php

/**
 * The settings enabled plugins add to core cards: what each declared, checked
 * when a document is saved, and drawn as data attributes on the card's outer
 * element when a page or the editor's preview shows it (issue 472). What is
 * offered is the snapshot recorded with the plugin's consent, never a manifest
 * nobody checked. The values live in the card's `plugins` attribute, by plugin
 * code, and stay when the plugin is off.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Attributes;

use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLabel;
use App\Domain\Plugins\PluginRecords;

final readonly class PluginCardAttributes
{
    /** The most plugins and values one card may carry, so a stored value stays small. */
    private const int MOST_VALUES = 40;

    /** The pattern of a plugin's code as a key. */
    private const string CODE = '/^[a-z][a-z0-9_-]{0,62}$/D';

    public function __construct(private PluginRecords $records) {}

    /**
     * The settings the enabled plugins offer on a card, by plugin code, each in the
     * person's language, in plugin name order then declared order.
     *
     * @return list<array{code: string, plugin: string, attributes: list<array{key: string, type: string, label: string, default: mixed, options: list<array{value: string, label: string}>}>}>
     */
    public function offered(string $card): array
    {
        $offered = [];
        $locale = app()->getLocale();

        foreach ($this->records->enabled() as $record) {
            $words = ManifestText::for($record->code);
            $own = [];

            foreach ($this->snapshot($record) as $entry) {
                if ($entry['card'] !== $card) {
                    continue;
                }

                $own[] = [
                    'key' => $entry['key'],
                    'type' => $entry['type'],
                    'label' => $words->text($entry['label'], $locale),
                    'default' => $entry['default'] ?? null,
                    'options' => array_map(fn (array $option): array => ['value' => $option['value'], 'label' => $words->text($option['label'], $locale)], $entry['options'] ?? []),
                ];
            }

            if ($own !== []) {
                $offered[] = ['code' => $record->code, 'plugin' => PluginLabel::of($record->name, $record->code, $locale), 'attributes' => $own];
            }
        }

        return $offered;
    }

    /**
     * Every setting the enabled plugins offer on the core cards, flat, for the
     * editor's manifest: the editor draws them in a card's settings and writes the
     * same data attributes in its preview.
     *
     * @return list<array{card: string, code: string, plugin: string, key: string, type: string, label: string, default: mixed, options: list<array{value: string, label: string}>}>
     */
    public function forBrowser(): array
    {
        $flat = [];

        foreach (CardAttributeDeclarations::CARDS as $card) {
            foreach ($this->offered($card) as $plugin) {
                foreach ($plugin['attributes'] as $attribute) {
                    $flat[] = ['card' => $card, 'code' => $plugin['code'], 'plugin' => $plugin['plugin'], ...$attribute];
                }
            }
        }

        return $flat;
    }

    /**
     * What is wrong with a card's `plugins` attribute, or null when it fits. An
     * enabled plugin's entry holds only settings it declares for this card, each
     * of its kind; the entry of a plugin that is off or gone is kept as it is,
     * checked only for its shape, so a save never drops it.
     */
    public function problem(string $card, mixed $plugins): ?string
    {
        if ($plugins === null || $plugins === []) {
            return null;
        }

        if (! is_array($plugins) || array_is_list($plugins)) {
            return __('A card’s plugin settings are an object of plugins.');
        }

        $declared = [];

        foreach ($this->records->enabled() as $record) {
            foreach ($this->snapshot($record) as $entry) {
                if ($entry['card'] === $card) {
                    $declared[$record->code][$entry['key']] = $entry;
                }
            }
        }

        $enabled = array_map(fn (PluginRecord $record): string => $record->code, $this->records->enabled());
        $count = 0;

        foreach ($plugins as $code => $values) {
            if (preg_match(self::CODE, (string) $code) !== 1 || ! is_array($values) || ($values !== [] && array_is_list($values))) {
                return __('A card’s plugin settings are an object of plugins, each an object of settings.');
            }

            foreach ($values as $key => $value) {
                if (++$count > self::MOST_VALUES) {
                    return __('A card holds at most :most plugin settings.', ['most' => self::MOST_VALUES]);
                }

                if (preg_match(CardAttributeDeclarations::KEY, (string) $key) !== 1) {
                    return __('A plugin setting’s key isn’t one Teme can keep.');
                }

                if ($value !== null && ! is_bool($value) && ! (is_string($value) && mb_strlen($value) <= CardAttributeDeclarations::TEXT)) {
                    return __('A plugin setting holds true or false, or text of at most :most characters.', ['most' => CardAttributeDeclarations::TEXT]);
                }

                if (! in_array((string) $code, $enabled, true)) {
                    continue;
                }

                $entry = $declared[(string) $code][(string) $key] ?? null;

                if ($entry === null) {
                    return __('The plugin :code doesn’t offer a “:key” setting on this card.', ['code' => (string) $code, 'key' => (string) $key]);
                }

                if ($value !== null && ! $this->fits($entry, $value)) {
                    return __('The “:key” setting of :code doesn’t take that value.', ['code' => (string) $code, 'key' => (string) $key]);
                }
            }
        }

        return null;
    }

    /**
     * The card's HTML with each declared setting that has a value written as
     * `data-{code}-{key}` on its outer element, so the plugin's script or styles
     * can act on it: a boolean as "1" only when true, text and a choice as they
     * are, escaped. Settings of a plugin that is off are not drawn.
     *
     * @param  array<string, mixed>  $attrs
     */
    public function mark(string $html, string $card, array $attrs): string
    {
        $plugins = $attrs['plugins'] ?? null;

        if (! is_array($plugins) || $plugins === [] || $html === '') {
            return $html;
        }

        $written = '';

        foreach ($this->offered($card) as $plugin) {
            $values = $plugins[$plugin['code']] ?? null;

            if (! is_array($values)) {
                continue;
            }

            foreach ($plugin['attributes'] as $attribute) {
                $value = $values[$attribute['key']] ?? null;
                $text = match (true) {
                    $attribute['type'] === 'boolean' => $value === true ? '1' : null,
                    is_string($value) && $value !== '' => $value,
                    default => null,
                };

                if ($text !== null && $this->fits($attribute, $value)) {
                    $written .= ' data-'.$plugin['code'].'-'.$attribute['key'].'="'.e($text).'"';
                }
            }
        }

        if ($written === '') {
            return $html;
        }

        // The first tag of the card is its outer element. The text is put in as it is: a backslash means nothing here (issue 1731).
        return (string) preg_replace_callback('/^\s*<[a-zA-Z][a-zA-Z0-9-]*/', fn (array $tag): string => $tag[0].$written, $html, 1);
    }

    /**
     * Each enabled plugin's values on a card, by plugin code, for those it declares
     * a setting for, as a plugin reads them from the card's data.
     *
     * @param  array<string, mixed>  $attrs
     *
     * @return array<string, array<string, bool|string>>
     */
    public function valuesOf(string $card, array $attrs): array
    {
        $plugins = $attrs['plugins'] ?? null;
        $found = [];

        foreach (is_array($plugins) ? $this->offered($card) : [] as $plugin) {
            $values = $plugins[$plugin['code']] ?? null;

            foreach ($plugin['attributes'] as $attribute) {
                $value = is_array($values) ? ($values[$attribute['key']] ?? null) : null;

                if ($value !== null && $this->fits($attribute, $value)) {
                    $found[$plugin['code']][$attribute['key']] = $value;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function fits(array $entry, mixed $value): bool
    {
        return match ($entry['type']) {
            'boolean' => is_bool($value),
            'text' => is_string($value) && mb_strlen($value) <= CardAttributeDeclarations::TEXT,
            'select' => is_string($value) && in_array($value, array_column($entry['options'] ?? [], 'value'), true),
            default => false,
        };
    }

    /**
     * The checked settings a record holds; none for a plugin that declares none.
     *
     * @return list<array{card: string, key: string, type: string, label: string, default?: mixed, options?: list<array{value: string, label: string}>}>
     */
    private function snapshot(PluginRecord $record): array
    {
        $entries = $record->consent['cardAttributes'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, is_array(...))) : [];
    }
}
