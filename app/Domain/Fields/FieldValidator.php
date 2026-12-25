<?php

/**
 * Checks the fields submitted for one content item against the registry and
 * returns them as they are stored: known keys only, each value normalised.
 * Missing fields are not filled in — defaults resolve when read. A
 * plugin's Search and social values are checked by PluginSearchFields.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fields;

use App\Domain\Plugins\Seo\PluginSearchFields;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class FieldValidator
{
    public function __construct(private readonly FieldRegistry $registry) {}

    /**
     * What the item holds, with the removed fields' values this person's
     * autosave holds on top: one typed before the field was removed may be
     * nowhere else yet, and Restore must still find it (issue 56).
     *
     * @param  array<string, mixed>  $stored  the working revision's fields
     * @param  array<string, mixed>  $autosaved  the fields of an autosave made on that revision
     *
     * @return array<string, mixed>
     *
     * @since 3.3.6
     */
    public function withAutosaved(string $contentType, array $stored, array $autosaved): array
    {
        $live = array_map(fn (Field $field): string => $field->key, $this->registry->forType($contentType));

        return [...$stored, ...array_intersect_key($autosaved, array_flip(array_diff($this->registry->storedKeys($contentType), $live)))];
    }

    /**
     * The fields as they are stored after this save: those sent, checked
     * where they differ from what the item holds, plus every removed field's
     * value from what the item holds.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $current  the fields the item holds now
     * @param  bool  $imported  whether an import sends them, which keeps a plugin's values while it is off (PluginSearchFields)
     * @param  string  $errorPrefix  put before each field's error key, as `fields.` for the editor, which shows an error under its field; the bare key for every other caller
     *
     * @return array<string, mixed>
     */
    public function validate(string $contentType, array $fields, array $current = [], bool $imported = false, string $errorPrefix = ''): array
    {
        // A plugin's Search and social values, one object under its key (docs/guides/developers/plugins/seo.md).
        $plugins = app(PluginSearchFields::class)->validate(
            $contentType,
            array_filter($fields, PluginSearchFields::isPluginKey(...), ARRAY_FILTER_USE_KEY),
            array_filter($current, PluginSearchFields::isPluginKey(...), ARRAY_FILTER_USE_KEY),
            $imported,
        );
        $fields = array_filter($fields, fn (string $key): bool => ! PluginSearchFields::isPluginKey($key), ARRAY_FILTER_USE_KEY);
        $current = array_filter($current, fn (string $key): bool => ! PluginSearchFields::isPluginKey($key), ARRAY_FILTER_USE_KEY);
        $declared = [];

        foreach ($this->registry->forType($contentType) as $field) {
            $declared[$field->key] = $field;
        }

        // A removed field's value travels with the item untouched, so Restore
        // finds it (docs/studies/content-and-fields.md §5.3): taken from what the
        // item stores, never from the request, which may send or omit it.
        $removed = array_diff_key(array_flip($this->registry->storedKeys($contentType)), $declared);
        $kept = array_intersect_key($current, $removed);
        $fields = array_diff_key($fields, $removed);

        $unknown = array_diff(array_keys($fields), array_keys($declared));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'fields' => __('These fields do not exist on a :type: :keys', ['type' => $contentType, 'keys' => implode(', ', $unknown)]),
            ]);
        }

        $rules = [];

        foreach ($fields as $key => $value) {
            // A value as the item already stores it was checked when stored: a
            // choice taken off the list stays, shown as itself.
            if (array_key_exists($key, $current) && $current[$key] === $value) {
                continue;
            }

            $rules[$key] = $declared[$key]->type->rules($declared[$key]);
        }

        try {
            Validator::make($fields, $rules)->validate();
        } catch (ValidationException $refusal) {
            if ($errorPrefix === '') {
                throw $refusal;
            }

            $keyed = [];

            foreach ($refusal->errors() as $key => $messages) {
                $keyed[$errorPrefix.$key] = $messages;
            }

            throw ValidationException::withMessages($keyed);
        }

        $stored = [];

        foreach ($fields as $key => $value) {
            $stored[$key] = array_key_exists($key, $current) && $current[$key] === $value
                ? $value
                : $declared[$key]->type->normalise($declared[$key], $value);
        }

        return [...$stored, ...$kept, ...$plugins];
    }
}
