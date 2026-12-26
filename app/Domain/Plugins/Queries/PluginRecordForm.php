<?php

/**
 * A record's form in a plugin's area (docs/plans/plugin-sockets-2.md, A9):
 * its sections and fields as declared, the choices core draws for content
 * types, terms and the theme's regions, and the values stored, read from
 * the plugin under AreaReads' budgets, or each field's empty value for a
 * new record.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Queries\ItemChoices;
use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\AreaSecrets;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Layout\FormLayouts;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use App\Domain\Users\Queries\AuthorOptions;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class PluginRecordForm
{
    public function __construct(
        private AreaReads $reads,
        private ContentTypeRegistry $types,
        private RegionDeclarations $regions,
        private AuthorOptions $authors,
        private FormLayouts $layouts,
    ) {}

    /**
     * The form's props; null when the record isn't declared, or $id names
     * one the plugin says doesn't exist.
     *
     * @return array{record: array{id: string, label: string, plural: string}, id: string|null, title: string, sections: list<array{id: string, label: string, description: string, side: bool, preview: array<string, mixed>|null, fields: list<array<string, mixed>>}>, values: array<string, mixed>, failed: string|null, deletable: bool, readOnly: bool, editor: string|null}|null
     */
    public function find(AreaPlugin $plugin, string $record, ?string $id, string $personId): ?array
    {
        $declared = $plugin->area->record($record);

        if ($declared === null) {
            return null;
        }

        $fields = $plugin->area->fields($record);
        $failed = null;
        $stored = [];

        if ($id !== null) {
            $read = $this->reads->values($plugin, $record, $id, $fields, AreaContexts::for($plugin->code, $personId), $failed);

            if ($read === null && $failed === null) {
                return null;
            }

            $stored = $read ?? [];
        }

        $values = [];

        foreach ($fields as $field) {
            $values[$field['key']] = array_key_exists($field['key'], $stored) ? $stored[$field['key']] : AreaForms::empty($field);
        }

        // A secret field shows whether it is set, and who saved it and when, never its value.
        $status = $id === null ? [] : AreaSecrets::status($plugin->code, $record, $id, $fields);

        foreach (AreaSecrets::fieldKeys($fields) as $secret) {
            $values[$secret] = $status[$secret] ?? ['set' => false, 'savedAt' => null, 'savedBy' => null];
        }

        // Drop accounts that are gone from each several-person field, and count them (issue 894).
        $removed = $this->dropGonePeople($fields, $values);

        // The options of each select whose choices come from the plugin, asked as the form opens.
        $answers = [];

        foreach ($declared['sections'] as $section) {
            foreach ($section['fields'] as $declaredField) {
                if (($declaredField['choices'] ?? null) !== 'plugin') {
                    continue;
                }

                $answerFailed = null;
                $answers[$declaredField['key']] = [
                    'choices' => $this->reads->fieldChoices($plugin, $record, $declaredField['key'], $answerFailed) ?? [],
                    'failed' => $answerFailed === null ? null : __(':plugin couldn’t list its :field this time. The :record keeps its saved :field, and you can save everything else. The fault is recorded under the plugin.', [
                        'plugin' => $plugin->label,
                        'field' => mb_strtolower(AreaWords::text($plugin->code, (string) $declaredField['label'])),
                        'record' => mb_strtolower(AreaWords::text($plugin->code, (string) $declared['label'])),
                    ]),
                ];
            }
        }

        $title = $id === null ? '' : (is_string($values[$declared['titleField']] ?? null) ? $values[$declared['titleField']] : '');
        $words = fn (string $english): string => AreaWords::text($plugin->code, $english);

        // Who may write is read once a form, and only when it has a person field.
        $writers = array_any($fields, fn (array $field): bool => $field['type'] === 'person')
            ? array_map(fn (array $author): array => ['value' => (string) $author['value'], 'label' => $author['label']], $this->authors->all())
            : [];
        $sections = array_map(fn (array $section): array => [
            'id' => $section['id'],
            'label' => $words($section['label']),
            'description' => $words($section['description']),
            'side' => $section['side'],
            'preview' => $section['preview'] === null ? null : $this->layouts->part($plugin->code, $section['preview']),
            'fields' => array_map(fn (array $field): array => $this->decorate($this->withChoices($this->field($field, $plugin), $answers), $values, $personId, $removed, $writers), $section['fields']),
        ], $declared['sections']);

        // A single person not in the field's list, such as an account that is gone, shows as nobody chosen, so a save doesn't send it.
        foreach ($sections as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['type'] === 'person' && $field['multiple'] !== true && ! in_array($values[$field['key']] ?? '', array_column($field['people'], 'value'), true)) {
                    $values[$field['key']] = '';
                }
            }
        }

        return [
            'record' => ['id' => $declared['id'], 'label' => $words($declared['label']), 'plural' => $words($declared['plural'])],
            'id' => $id,
            'title' => $title,
            'sections' => $sections,
            'values' => $values,
            'failed' => $failed,
            'deletable' => in_array('delete', $plugin->area->actions($record), true),
            'readOnly' => $declared['readOnly'],
            'editor' => $declared['item'] && $id !== null ? self::editor($id, $personId) : null,
        ];
    }

    /**
     * The address that opens this item in the editor, or null when it isn't
     * one the person may edit.
     */
    private static function editor(string $id, string $personId): ?string
    {
        $content = Str::isUlid($id) ? Content::query()->find($id) : null;

        return $content !== null && User::query()->find($personId)?->can('update', $content) === true
            ? route('content.edit', ['content' => $content->id], false)
            : null;
    }

    /**
     * One field as the form draws it: its words, its bounds, its rule, and
     * for a select, a picker or a repeater, its choices or sub-fields.
     *
     * @param  array<string, mixed>  $field
     *
     * @return array<string, mixed>
     */
    private function field(array $field, AreaPlugin $plugin): array
    {
        $words = fn (mixed $english): string => AreaWords::text($plugin->code, is_string($english) ? $english : '');
        $options = is_array($field['options']) ? $field['options'] : [];
        $type = (string) $field['type'];

        $choices = match ($type) {
            'select', 'multiselect' => array_map(fn (mixed $value, mixed $label): array => ['value' => (string) $value, 'label' => $words($label)], array_keys($options), array_values($options)),
            'types' => array_map(fn ($contentType): array => ['value' => $contentType->key, 'label' => $contentType->plural], $this->types->all()),
            // A terms field searches as the person types, for both ways it stores terms: no list is sent.
            'terms' => [],
            'region' => array_map(fn (string $slug, array $region): array => ['value' => $slug, 'label' => $region['label']], array_keys($this->regions->forActive()), array_values($this->regions->forActive())),
            default => [],
        };

        return [
            'key' => $field['key'],
            'type' => $type,
            'label' => $words($field['label']),
            'description' => $words($field['description']),
            'required' => $field['required'],
            'min' => $field['min'],
            'max' => $field['max'],
            'maxLength' => $field['maxLength'],
            'visibleWhen' => $field['visibleWhen'],
            'scripts' => $field['scripts'],
            'choices' => $choices,
            'choicesFailed' => null,
            'fromPlugin' => ($field['choices'] ?? null) === 'plugin',
            'storeAs' => $type === 'terms' ? ($field['storeAs'] ?? 'id') : null,
            'taxonomy' => $type === 'terms' && is_string($field['taxonomy']) ? $field['taxonomy'] : null,
            'taxonomySingular' => $type === 'terms' && is_string($field['taxonomy']) ? $this->singular($field['taxonomy']) : null,
            'taxonomyPlural' => $type === 'terms' && is_string($field['taxonomy']) ? $this->plural($field['taxonomy']) : null,
            'plugin' => $plugin->label,
            'chips' => [],
            'stale' => [],
            // A person field: who may write, and whether several may be chosen (issue 894).
            'multiple' => $type === 'person' ? ($field['multiple'] ?? false) === true : false,
            // A secret field: whether a key can be generated for it.
            'generate' => $type === 'secret' && is_int($field['generate'] ?? null),
            'people' => [],
            'removed' => 0,
            'fields' => array_map(fn (array $sub): array => $this->field($sub, $plugin), is_array($field['fields']) ? array_values($field['fields']) : []),
            'minItems' => $field['minItems'],
            'maxItems' => $field['maxItems'],
            'itemLabel' => $words($field['itemLabel']),
            'itemTitle' => $field['itemTitle'],
            'layout' => $this->layouts->of($plugin->code, $field['layout'] ?? null),
            'empty' => AreaForms::empty($field),
        ];
    }

    /**
     * A taxonomy's singular name in the admin's language, in lower case, as a sentence needs it.
     */
    private function singular(string $taxonomy): string
    {
        return app(TaxonomyRegistry::class)->has($taxonomy)
            ? mb_strtolower(app(TaxonomyRegistry::class)->get($taxonomy)->singular)
            : $taxonomy;
    }

    /**
     * A taxonomy's plural name in the admin's language, in lower case, as a sentence needs it.
     */
    private function plural(string $taxonomy): string
    {
        return app(TaxonomyRegistry::class)->has($taxonomy)
            ? mb_strtolower(app(TaxonomyRegistry::class)->get($taxonomy)->plural)
            : $taxonomy;
    }

    /**
     * A field whose choices the plugin listed: its options, or the line that
     * says it couldn't list them this time.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, array{choices: list<array{value: string, label: string}>, failed: string|null}>  $answers
     *
     * @return array<string, mixed>
     */
    private function withChoices(array $field, array $answers): array
    {
        if (! array_key_exists($field['key'], $answers)) {
            return $field;
        }

        $field['choices'] = $answers[$field['key']]['choices'];
        $field['choicesFailed'] = $answers[$field['key']]['failed'];

        return $field;
    }

    /**
     * What a picker field needs beside its value: the chips of the chosen
     * items (only those the person may open), for a terms field that
     * stores slugs, each chip's name and the slugs no term has now, and for
     * a person field, who may write (issue 894).
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $values
     * @param  array<string, int>  $removed  each several-person field's accounts that are gone, by key
     * @param  list<array{value: string, label: string}>  $writers  who may write, read once for the form
     *
     * @return array<string, mixed>
     */
    private function decorate(array $field, array $values, string $personId, array $removed = [], array $writers = []): array
    {
        // A repeater's pickers get the chips of every item's choices: a chip is only looked up by its value.
        if ($field['type'] === 'repeater') {
            $items = is_array($values[$field['key']] ?? null) ? array_values(array_filter($values[$field['key']], is_array(...))) : [];
            $field['fields'] = array_map(function (array $sub) use ($items, $personId, $writers): array {
                $all = array_merge(...array_map(fn (array $item): array => is_array($item[$sub['key']] ?? null) ? array_values($item[$sub['key']]) : [], $items));

                return $this->decorate($sub, [$sub['key'] => array_values(array_unique(array_filter($all, is_string(...))))], $personId, [], $writers);
            }, $field['fields']);

            return $field;
        }

        $stored = is_array($values[$field['key']] ?? null) ? array_values(array_filter($values[$field['key']], is_string(...))) : [];

        if ($field['type'] === 'items') {
            $readable = AreaForms::readableItems($stored, $personId);
            $found = $readable === [] ? [] : Content::query()->whereIn('id', $readable)->get(['id', 'title', 'type'])->keyBy('id');
            $field['chips'] = array_map(fn (string $id): array => [
                'value' => $id,
                'label' => (string) ($found[$id]->title ?? ''),
                'kind' => ItemChoices::kindLabel((string) ($found[$id]->type ?? '')),
                // Where a record that is only for reading leads (issue 1187); readableItems() keeps those the person may open.
                'href' => route('content.edit', ['content' => $id], false),
            ], array_values(array_filter($stored, fn (string $id): bool => in_array($id, $readable, true))));
        }

        if ($field['type'] === 'terms' && $field['storeAs'] !== 'slug') {
            $taxonomy = is_string($field['taxonomy'] ?? null) ? $field['taxonomy'] : '';
            $names = $stored === [] ? [] : DB::table('terms')->where('taxonomy', $taxonomy)->whereIn('id', $stored)->pluck('name', 'id')->all();
            $field['chips'] = array_map(fn (string $id): array => ['value' => $id, 'label' => isset($names[$id]) ? (string) $names[$id] : null], $stored);
        }

        if ($field['type'] === 'terms' && $field['storeAs'] === 'slug') {
            $taxonomy = is_string($field['taxonomy'] ?? null) ? $field['taxonomy'] : '';
            $names = $stored === [] ? [] : DB::table('terms')->where('taxonomy', $taxonomy)->whereIn('slug', $stored)->pluck('name', 'slug')->all();
            $field['chips'] = array_map(fn (string $slug): array => ['value' => $slug, 'label' => isset($names[$slug]) ? (string) $names[$slug] : null], $stored);
            $field['stale'] = array_values(array_diff($stored, AreaForms::termSlugs($taxonomy, $stored)));
        }

        if ($field['type'] === 'person') {
            $people = $writers;
            $chosen = $values[$field['key']] ?? '';

            foreach (($field['multiple'] ?? false) === true ? (is_array($chosen) ? $chosen : []) : [$chosen] as $id) {
                if (is_string($id) && preg_match('/^[1-9][0-9]{0,18}$/', $id) === 1 && ! in_array($id, array_column($people, 'value'), true)) {
                    $name = DB::table('users')->where('id', (int) $id)->value('name');

                    if (is_string($name)) {
                        $people[] = ['value' => $id, 'label' => $name];
                    }
                }
            }

            $field['people'] = $people;

            if (($field['multiple'] ?? false) === true) {
                $field['removed'] = $removed[$field['key']] ?? 0;
            }
        }

        return $field;
    }

    /**
     * Drops from each several-person field's stored list the accounts that
     * no longer exist, and counts them by key (issue 894). The form shows
     * the rest, so a save keeps only what the form shows.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values  by reference: the stored values, with the gone accounts dropped
     *
     * @return array<string, int>
     */
    private function dropGonePeople(array $fields, array &$values): array
    {
        $removed = [];

        foreach ($fields as $field) {
            if ($field['type'] !== 'person' || ($field['multiple'] ?? false) !== true || ! is_array($values[$field['key']] ?? null)) {
                continue;
            }

            $ids = array_values(array_filter(array_map(strval(...), array_filter($values[$field['key']], is_scalar(...))), fn (string $id): bool => $id !== ''));
            $existing = DB::table('users')->whereIn('id', array_map(intval(...), $ids))->pluck('id')->map(strval(...))->all();
            $kept = array_values(array_filter($ids, fn (string $id): bool => in_array($id, $existing, true)));

            $values[$field['key']] = $kept;
            $removed[$field['key']] = count($ids) - count($kept);
        }

        return $removed;
    }
}
