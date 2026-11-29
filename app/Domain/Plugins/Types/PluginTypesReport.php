<?php

/**
 * Says in words what applying a plugin's types file changed on the site,
 * from the report its row keeps (docs/architecture/plugins.md, *Content
 * types from a plugin*): what it took over, updated, added and gave back.
 *
 * @package Teme
 * @since   1.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Types;

use App\Domain\Fields\FieldRegistry;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Support\Arr;

final class PluginTypesReport
{
    /**
     * The sentences for $report, joined; empty when it changed nothing a
     * person needs told. Types and taxonomies are named by their plural
     * name and fields only counted, so a plugin with dozens of fields still
     * gets a notice that fits a toast.
     *
     * @param  array<string, mixed>  $report
     */
    public static function sentence(array $report): string
    {
        $taxonomies = is_array($report['taxonomies'] ?? null) ? $report['taxonomies'] : [];
        $adopted = self::listed($report, 'adopted');
        $released = self::listed($report, 'released');
        $added = self::things([...self::names($report['added'] ?? []), ...self::names($taxonomies['added'] ?? [])], self::names($report['fieldsAdded'] ?? []));
        $took = self::things($adopted['kinds'], $adopted['fields']);
        $changed = self::things(
            array_values(array_diff([...self::names($report['updated'] ?? []), ...self::names($taxonomies['updated'] ?? [])], $adopted['kinds'])),
            [],
        );
        $fields = self::names($report['fieldsUpdated'] ?? []);
        $sentences = [];

        if ($added !== []) {
            $sentences[] = __('Added :names.', ['names' => self::join($added)]);
        }

        if ($took !== []) {
            $sentences[] = __('Took over :names, keeping their items.', ['names' => self::shortJoin($took)]);
        }

        if ($changed !== []) {
            $sentences[] = __('Changed :names to match its file.', ['names' => self::join($changed)]);
        }

        if ($fields !== [] && $added === [] && $took === [] && $changed === []) {
            $sentences[] = __('Changed :fields.', ['fields' => self::count($fields)]);
        }

        $gone = self::things($released['kinds'], $released['fields']);

        if ($gone !== []) {
            $sentences[] = __('Its file no longer has :names, so they stay as this site’s own, with their items.', ['names' => self::join($gone)]);
        }

        return implode(' ', $sentences);
    }

    /**
     * What the Plugins row's "What changed" disclosure lists: each outcome
     * (Added, Took over, keeping their items, Changed, No longer in its file), then each type
     * or taxonomy under it with field labels. Empty when nothing changed.
     *
     * @param  array<string, mixed>  $report
     *
     * @return list<array{outcome: string, types: list<array{handle: string, label: string, fields: list<string>}>}>
     *
     * @since 1.9.1
     */
    public static function groups(array $report): array
    {
        $taxonomies = is_array($report['taxonomies'] ?? null) ? $report['taxonomies'] : [];
        $adopted = self::listed($report, 'adopted');
        $released = self::listed($report, 'released');
        $updated = array_values(array_diff(
            [...self::names($report['updated'] ?? []), ...self::names($taxonomies['updated'] ?? [])],
            $adopted['kinds'],
        ));

        $outcomes = [
            [
                'outcome' => __('Added'),
                'kinds' => [...self::names($report['added'] ?? []), ...self::names($taxonomies['added'] ?? [])],
                'fields' => self::names($report['fieldsAdded'] ?? []),
            ],
            [
                'outcome' => __('Took over, keeping their items'),
                'kinds' => $adopted['kinds'],
                'fields' => $adopted['fields'],
            ],
            [
                'outcome' => __('Changed'),
                'kinds' => $updated,
                'fields' => self::names($report['fieldsUpdated'] ?? []),
            ],
            [
                'outcome' => __('No longer in its file'),
                'kinds' => $released['kinds'],
                'fields' => $released['fields'],
            ],
        ];

        $groups = [];

        foreach ($outcomes as $outcome) {
            $types = self::typesUnder($outcome['kinds'], $outcome['fields']);

            if ($types === []) {
                continue;
            }

            $groups[] = [
                'outcome' => $outcome['outcome'],
                'types' => $types,
            ];
        }

        return $groups;
    }

    /**
     * Each kind, then each field's type (or the field's own name when it
     * has no type.handle form), with field labels deduplicated by handle.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $fields
     *
     * @return list<array{handle: string, label: string, fields: list<string>}>
     */
    private static function typesUnder(array $kinds, array $fields): array
    {
        /** @var array<string, list<string>> $handlesByType */
        $handlesByType = [];
        /** @var list<string> $ownNames field names with no type.handle form */
        $ownNames = [];

        foreach ($kinds as $kind) {
            $handlesByType[$kind] ??= [];
        }

        foreach (array_values(array_unique($fields)) as $name) {
            $dot = strpos($name, '.');

            if ($dot === false) {
                if (! in_array($name, $ownNames, true) && ! array_key_exists($name, $handlesByType)) {
                    $ownNames[] = $name;
                }

                continue;
            }

            $type = substr($name, 0, $dot);
            $handle = substr($name, $dot + 1);
            $handlesByType[$type] ??= [];

            if (! in_array($handle, $handlesByType[$type], true)) {
                $handlesByType[$type][] = $handle;
            }
        }

        $types = [];

        foreach ($handlesByType as $key => $handles) {
            $labels = self::fieldLabelsFor($key);
            $types[] = [
                'handle' => $key,
                'label' => self::plural($key),
                'fields' => array_map(
                    fn (string $handle): string => $labels[$handle] ?? $handle,
                    $handles,
                ),
            ];
        }

        foreach ($ownNames as $name) {
            $types[] = [
                'handle' => $name,
                'label' => $name,
                'fields' => [],
            ];
        }

        return $types;
    }

    /**
     * Handle → label for one type, from the registry once. FieldRegistry
     * already caches stored() / removed() after the first read.
     *
     * @return array<string, string>
     */
    private static function fieldLabelsFor(string $type): array
    {
        $registry = app(FieldRegistry::class);
        $labels = [];

        foreach ($registry->stored($type) as $field) {
            $labels[$field->handle] = $field->label;
        }

        foreach ($registry->removed($type) as $field) {
            $labels[$field->handle] ??= $field->label;
        }

        return $labels;
    }

    /**
     * The names a sentence lists: each type or taxonomy by its plural name, then how many fields.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $fields
     *
     * @return list<string>
     */
    private static function things(array $kinds, array $fields): array
    {
        $names = array_map(self::plural(...), $kinds);

        return $fields === [] ? $names : [...$names, self::count($fields)];
    }

    /**
     * "1 field" or "40 fields".
     *
     * @param  list<string>  $fields
     */
    private static function count(array $fields): string
    {
        return trans_choice(':n field|:n fields', count($fields), ['n' => (string) count($fields)]);
    }

    /**
     * A type's or taxonomy's plural name, or its key when neither is registered.
     */
    private static function plural(string $key): string
    {
        if (app(ContentTypeRegistry::class)->has($key)) {
            return app(ContentTypeRegistry::class)->get($key)->plural;
        }

        return app(TaxonomyRegistry::class)->has($key) ? app(TaxonomyRegistry::class)->get($key)->plural : $key;
    }

    /**
     * @param  array<string, mixed>  $report
     *
     * @return array{kinds: list<string>, fields: list<string>}
     */
    private static function listed(array $report, string $key): array
    {
        $kinds = is_array($report[$key] ?? null) ? $report[$key] : [];

        return ['kinds' => [...self::names($kinds['types'] ?? []), ...self::names($kinds['taxonomies'] ?? [])], 'fields' => self::names($kinds['fields'] ?? [])];
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, is_string(...))) : [];
    }

    /**
     * @param  list<string>  $names
     */
    private static function join(array $names): string
    {
        return Arr::join($names, ', ', ' '.__('and').' ');
    }

    /**
     * A short list for the toast: the first two names, then how many more.
     *
     * @param  list<string>  $names
     */
    private static function shortJoin(array $names): string
    {
        if (count($names) <= 3) {
            return self::join($names);
        }

        return __(':first, :second and :n more', [
            'first' => $names[0],
            'second' => $names[1],
            'n' => (string) (count($names) - 2),
        ]);
    }
}
