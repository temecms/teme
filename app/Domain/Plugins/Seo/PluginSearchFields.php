<?php

/**
 * The plugins' own fields on items (docs/guides/developers/plugins/seo.md):
 * which a content type shows, as a tab in Search and social or a section in
 * the editor's side panel, and their values as an item's fields keep them,
 * one object under each plugin's key, typed and checked as declared, and
 * the words of those marked for search. A value of a plugin that doesn't
 * show its fields now travels with the item untouched, as a removed field's
 * does.
 *
 * @package Teme
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Seo;

use App\Domain\Plugins\ManifestText;
use App\Domain\Types\CoreTypes;
use Illuminate\Validation\ValidationException;

final readonly class PluginSearchFields
{
    /** What every plugin's key in an item's fields starts with. */
    public const string PREFIX = 'plugin_';

    /** The longest text an import keeps for a plugin that is off, as the longest any field takes. */
    public const int LONGEST_IMPORTED = 2_000;

    public function __construct(
        private SeoPlugins $plugins,
        private SeoValidator $validator,
        private PluginFieldChoices $choices,
    ) {}

    /**
     * The sections a content type shows, by the key their values are kept
     * under. A section naming every type is shown on all but a theme's region.
     *
     * @return array<string, array{plugin: SeoPlugin, section: array{label: string, description: string, types: list<string>, position: string, placement: string, fields: list<array<string, mixed>>}}>
     */
    public function for(string $type): array
    {
        $sections = [];

        foreach ($this->plugins->all() as $plugin) {
            $section = SeoDeclarations::section($plugin->manifest);
            $everyType = $section !== null && $section['types'] === [SeoValidator::EVERY_TYPE] && $type !== CoreTypes::REGION;

            if ($section !== null && ($everyType || in_array($type, $section['types'], true))) {
                $sections[SeoDeclarations::fieldsKey($plugin->code)] = ['plugin' => $plugin, 'section' => $section];
            }
        }

        return $sections;
    }

    /**
     * Whether a key of an item's fields is a plugin's.
     */
    public static function isPluginKey(string $key): bool
    {
        return str_starts_with($key, self::PREFIX);
    }

    /**
     * The plugins' values as the item keeps them after this save: those sent
     * for a tab the type shows, each checked against its field; and every
     * other plugin's from what the item holds, whatever was sent for it. An
     * import also keeps, as they came, the values of a plugin not shown here
     * that the item doesn't hold yet, so they wait for it (issue 856).
     *
     * @param  array<string, mixed>  $sent  the plugins' keys sent with the save
     * @param  array<string, mixed>  $current  the fields the item holds now
     * @param  bool  $imported  whether the save is an import's
     *
     * @return array<string, array<string, mixed>>
     *
     * @throws ValidationException for a value its field doesn't take, or a key it doesn't declare
     */
    public function validate(string $type, array $sent, array $current, bool $imported = false): array
    {
        if ($sent === [] && $current === []) {
            return [];
        }

        $sections = $this->for($type);
        $stored = [];
        $errors = [];

        // Kept as they are: a plugin's values whose tab isn't shown, and any not sent this time.
        foreach ($current as $key => $value) {
            if (self::isPluginKey($key) && (! isset($sections[$key]) || ! array_key_exists($key, $sent)) && is_array($value)) {
                $stored[$key] = $value;
            }
        }

        foreach ($sent as $key => $values) {
            if ($imported && ! isset($sections[$key]) && ! isset($stored[$key]) && self::carried($values)) {
                $stored[$key] = $values;

                continue;
            }

            if (! isset($sections[$key]) || $values === null) {
                continue;
            }

            if (! is_array($values) || ($values !== [] && array_is_list($values))) {
                $errors["fields.{$key}"] = __('These values must be an object of the tab’s fields.');

                continue;
            }

            $fields = array_column($sections[$key]['section']['fields'], null, 'key');
            $held = is_array($current[$key] ?? null) ? $current[$key] : [];
            $kept = [];

            foreach ($values as $name => $value) {
                $field = $fields[$name] ?? null;

                // A list's blank lines, which the request makes null, are left out before it is checked.
                if (($field['type'] ?? null) === 'list' && is_array($value) && array_is_list($value)) {
                    $value = array_values(array_filter($value, fn (mixed $entry): bool => $entry !== null && (! is_string($entry) || trim($entry) !== '')));
                }

                // What the item already holds, sent back as it is: an import's key the plugin doesn't declare, or a value its field doesn't take, is dropped, never a reason to refuse the save.
                $unchanged = array_key_exists($name, $held) && $held[$name] === $value;

                if ($unchanged && ($field === null || ! $this->validator->fits($field, $value))) {
                    continue;
                }

                if ($field === null) {
                    $errors["fields.{$key}.{$name}"] = __('“:tab” has no field :name.', ['tab' => $sections[$key]['section']['label'], 'name' => (string) $name]);
                } elseif (! $this->validator->fits($field, $value) || (! $unchanged && ! $imported && ! $this->offered($sections[$key]['plugin'], $field, $value))) {
                    $errors["fields.{$key}.{$name}"] = __('“:label” doesn’t take that value.', ['label' => (string) $field['label']]);
                } elseif ($this->validator->onThisSite($field, $value)) {
                    $errors["fields.{$key}.{$name}"] = __('“:label” is on this site. Teme writes the site’s own addresses itself, so they stay right if it moves.', ['label' => (string) $field['label']]);
                } elseif (! in_array($tidied = self::tidy($field, $value), [null, '', []], true)) {
                    $kept[(string) $name] = $tidied;
                }
            }

            if ($kept !== []) {
                $stored[$key] = $kept;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $stored;
    }

    /**
     * Whether a value newly chosen is one the plugin lists, for a select whose
     * choices come from it; true for any other field, and while the plugin
     * can't list them, so a save is never lost to a service that is down.
     *
     * @param  array<array-key, mixed>  $field
     */
    private function offered(SeoPlugin $plugin, array $field, mixed $value): bool
    {
        if (($field['choices'] ?? null) !== SeoValidator::PLUGIN_CHOICES || $value === null) {
            return true;
        }

        $offered = $this->choices->of($plugin, (string) $field['key']);

        return $offered === null || in_array($value, array_column($offered, 'value'), true);
    }

    /**
     * The words of the values whose fields are marked for search, from the
     * sections this type shows, for the item's search text.
     *
     * @param  array<array-key, mixed>  $fields  the item's fields as stored
     *
     * @return list<string>
     */
    public function searchWords(string $type, array $fields): array
    {
        $words = [];

        foreach ($this->for($type) as $key => ['section' => $section]) {
            $values = is_array($fields[$key] ?? null) ? $fields[$key] : [];

            foreach ($section['fields'] as $field) {
                $value = $values[$field['key']] ?? null;

                if (($field['search'] ?? false) !== true || $value === null) {
                    continue;
                }

                foreach (is_array($value) ? $value : [$value] as $entry) {
                    if (is_string($entry) && trim($entry) !== '') {
                        $words[] = trim($entry);
                    }
                }
            }
        }

        return $words;
    }

    /**
     * Whether an imported plugin's values have the shape any section's take:
     * an object of at most the most fields, each a plain value or a list of
     * them, and no text longer than any field takes.
     */
    private static function carried(mixed $values): bool
    {
        $fits = fn (mixed $value): bool => is_scalar($value) && (! is_string($value) || mb_strlen($value) <= self::LONGEST_IMPORTED);

        return is_array($values) && $values !== [] && ! array_is_list($values) && count($values) <= SeoValidator::MOST_FIELDS
            && array_all($values, fn (mixed $value): bool => $fits($value) || (is_array($value) && array_is_list($value) && count($value) <= SeoValidator::MOST_LIST_ENTRIES && array_all($value, fn (mixed $entry): bool => $fits($entry))));
    }

    /**
     * A value as it is stored: text trimmed, and a list's entries trimmed,
     * with the empty ones left out.
     *
     * @param  array<array-key, mixed>  $field
     */
    private static function tidy(array $field, mixed $value): mixed
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (($field['type'] ?? null) === 'list' && is_array($value)) {
            return array_values(array_filter(array_map(fn (mixed $entry): string => trim((string) $entry), $value), fn (string $entry): bool => $entry !== ''));
        }

        return $value;
    }

    /**
     * One plugin's values on an item, by key; none when it keeps none.
     *
     * @param  array<array-key, mixed>  $fields  the item's fields as stored
     *
     * @return array<string, mixed>
     */
    public static function valuesOf(string $code, array $fields): array
    {
        $values = $fields[SeoDeclarations::fieldsKey($code)] ?? [];

        return is_array($values) && ! array_is_list($values) ? $values : [];
    }

    /**
     * The fields each plugin also shows in Quick edit for a type (issue
     * 1841), by its key, name and code; a plugin with none is left out. No
     * plugin is asked anything, so a list costs the same with them.
     *
     * @return list<array{key: string, code: string, plugin: string, fields: list<array<string, mixed>>}>
     */
    public function quickEditFor(string $type): array
    {
        $groups = [];

        foreach ($this->for($type) as $key => ['plugin' => $plugin, 'section' => $section]) {
            $fields = array_values(array_filter($section['fields'], fn (array $field): bool => ($field['quickEdit'] ?? false) === true));

            if ($fields !== []) {
                $groups[] = ['key' => $key, 'code' => $plugin->code, 'plugin' => $plugin->label, 'fields' => $this->drawn($plugin, $fields)];
            }
        }

        return $groups;
    }

    /**
     * An item's values for the fields Quick edit shows, by each plugin's key.
     *
     * @param  list<array{key: string, code: string, plugin: string, fields: list<array<string, mixed>>}>  $groups  quickEditFor()'s
     * @param  array<array-key, mixed>  $fields  the item's fields as stored
     *
     * @return array<string, array<string, mixed>>
     */
    public static function quickEditValues(array $groups, array $fields): array
    {
        $values = [];

        foreach ($groups as $group) {
            $values[$group['key']] = array_intersect_key(self::valuesOf($group['code'], $fields), array_flip(array_column($group['fields'], 'key')));
        }

        return $values;
    }

    /**
     * Some of the plugins' values among the rest the item holds: each
     * plugin's object whole, as a save sends it, so a value not given stays.
     *
     * @param  array<array-key, mixed>  $some  by each plugin's key, only the values to change
     * @param  array<array-key, mixed>  $current  the fields the item holds now
     *
     * @return array<string, mixed>
     */
    public static function among(array $some, array $current): array
    {
        $whole = [];

        foreach ($some as $key => $values) {
            if (self::isPluginKey((string) $key) && is_array($values)) {
                $whole[(string) $key] = [...(is_array($current[$key] ?? null) ? $current[$key] : []), ...$values];
            }
        }

        return $whole;
    }

    /**
     * The sections as the editor draws them: each plugin's key, name and
     * code, its section's words, placement and place, and its fields.
     *
     * @return list<array{key: string, code: string, plugin: string, label: string, description: string, position: string, placement: string, fields: list<array<string, mixed>>}>
     */
    public function tabsFor(string $type): array
    {
        $tabs = [];
        $locale = app()->getLocale();

        foreach ($this->for($type) as $key => ['plugin' => $plugin, 'section' => $section]) {
            $words = ManifestText::for($plugin->code);
            $text = fn (mixed $english): string => is_string($english) ? $words->text($english, $locale) : '';

            $tabs[] = [
                'key' => $key,
                'code' => $plugin->code,
                'plugin' => $plugin->label,
                'label' => $text($section['label']),
                'description' => $text($section['description']),
                'position' => $section['position'],
                'placement' => $section['placement'],
                'fields' => $this->drawn($plugin, $section['fields']),
            ];
        }

        return $tabs;
    }

    /**
     * A section's fields as a screen draws them, their words in the admin's
     * language, and a select's options from the plugin where it lists them.
     *
     * @param  list<array<string, mixed>>  $fields
     *
     * @return list<array<string, mixed>>
     */
    private function drawn(SeoPlugin $plugin, array $fields): array
    {
        $words = ManifestText::for($plugin->code);
        $locale = app()->getLocale();
        $text = fn (mixed $english): string => is_string($english) ? $words->text($english, $locale) : '';
        $summaryKeys = array_values(array_filter($fields, fn (array $field): bool => ($field['summary'] ?? false) === true));

        return array_map(fn (array $field): array => [
            'key' => (string) $field['key'],
            'type' => (string) $field['type'],
            'label' => $text($field['label']),
            'description' => $text($field['description'] ?? null),
            'maxLength' => in_array($field['type'], ['text', 'textarea', 'url', 'email', 'list'], true) ? (is_int($field['maxLength'] ?? null) ? $field['maxLength'] : SeoValidator::FIELD_TYPES[$field['type']]) : null,
            'choices' => $field['choices'] ?? null,
            'options' => ($field['choices'] ?? null) === SeoValidator::PLUGIN_CHOICES ? $this->choices->of($plugin, (string) $field['key']) ?? [] : (is_array($field['options'] ?? null) ? array_map(fn (int|string $value, mixed $label): array => ['value' => (string) $value, 'label' => $text($label)], array_keys($field['options']), $field['options']) : []),
            'min' => $field['min'] ?? null,
            'max' => $field['max'] ?? null,
            'summary' => $summaryKeys === [] ? $field === $fields[0] : ($field['summary'] ?? false) === true,
        ], $fields);
    }
}
