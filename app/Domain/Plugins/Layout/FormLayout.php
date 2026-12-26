<?php

/**
 * How a plugin asks its fields and sections to look on the forms Teme draws:
 * a field's `layout` and a section's `preview` and `side` in the manifest, read
 * and checked in one place for settings, records and repeaters alike
 * (docs/guides/developers/plugins/form-layout.md). It never changes what a field
 * stores, or how a value is checked.
 *
 * @package Teme
 * @since   4.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Layout;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Area\PluginPermissions;

final class FormLayout
{
    /** What the plugin's settings form is called where a record's id would stand. */
    public const string SETTINGS = 'settings';

    /** How much of a row a field takes; the whole of it when it doesn't say. */
    public const array WIDTHS = ['half', 'third'];

    /** How a field may look instead of its usual control. */
    public const array LOOKS = ['buttons', 'pictures', 'slider'];

    /** What may stand above a field. */
    public const array KINDS = ['heading', 'note', 'line', 'picture'];

    /** The most things above one field. */
    public const int MOST_ABOVE = 4;

    /** The longest help behind a field's question mark, in characters. */
    public const int LONGEST_HELP = 600;

    /** The types whose control a plugin may draw itself. */
    public const array OWN_CONTROLS = ['text', 'textarea', 'number', 'boolean', 'select', 'multiselect', 'email', 'url', 'urls', 'color', 'time', 'datetime', 'term', 'terms', 'type', 'types', 'items', 'region', 'person'];

    /**
     * What is wrong with every `layout`, `preview` and `side` the manifest declares.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function errors(array $contributes): array
    {
        $errors = [];

        foreach (self::fields($contributes) as ['name' => $name, 'field' => $field]) {
            if (array_key_exists('layout', $field)) {
                array_push($errors, ...self::layoutErrors($name, $field, $contributes));
            }
        }

        foreach (self::list($contributes['settingsSections'] ?? null) as $section) {
            array_push($errors, ...self::previewErrors($section, $contributes));
        }

        foreach (self::records($contributes) as $record) {
            $sections = self::list($record['sections'] ?? null);

            foreach ($sections as $section) {
                array_push($errors, ...self::previewErrors($section, $contributes));

                if (array_key_exists('side', $section) && ! is_bool($section['side'])) {
                    $errors[] = __('A section’s side must be true or false.');
                }

                if (($section['side'] ?? false) === true && array_key_exists('preview', $section)) {
                    $errors[] = __('A section at the side has no room for a preview.');
                }
            }

            if ($sections !== [] && array_all($sections, fn (array $section): bool => ($section['side'] ?? false) === true)) {
                $errors[] = __('A record’s form needs a section that isn’t at the side.');
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * One field as a form declares it, by its key, or `repeater.field` inside a
     * repeater; null when the form has none.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return array<array-key, mixed>|null
     */
    public static function find(array $contributes, string $form, string $key): ?array
    {
        foreach (self::fields($contributes) as $each) {
            if ($each['form'] === $form && $each['key'] === $key) {
                return $each['field'];
            }
        }

        return null;
    }

    /**
     * The pictures the plugin's forms and pages show, by their paths in its package.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function pictures(array $contributes): array
    {
        $pictures = [];

        foreach (self::fields($contributes) as ['field' => $field]) {
            $layout = is_array($field['layout'] ?? null) ? $field['layout'] : [];
            array_push($pictures, ...array_filter(is_array($layout['pictures'] ?? null) ? array_values($layout['pictures']) : [], is_string(...)));

            foreach (self::list($layout['above'] ?? null) as $thing) {
                if (is_string($thing['image'] ?? null)) {
                    $pictures[] = $thing['image'];
                }
            }
        }

        // And those the pages it draws from parts may show.
        foreach (self::list(is_array($contributes['area'] ?? null) ? ($contributes['area']['pages'] ?? null) : null) as $page) {
            array_push($pictures, ...array_filter(is_array($page['pictures'] ?? null) ? $page['pictures'] : [], is_string(...)));
        }

        return array_values(array_unique($pictures));
    }

    /**
     * Whom a part of a form is for when its page doesn't say: whoever may open the
     * area, where one of its records' forms draws the part; null for any other page.
     *
     * @param  array<array-key, mixed>  $contributes
     */
    public static function permission(array $contributes, string $code, string $page): ?string
    {
        $area = is_array($contributes['area'] ?? null) ? $contributes['area'] : [];

        if (! is_string($area['permission'] ?? null)) {
            return null;
        }

        $drawn = array_any(self::fields($contributes), fn (array $each): bool => $each['form'] !== self::SETTINGS && is_array($each['field']['layout'] ?? null) && ($each['field']['layout']['control'] ?? null) === $page)
            || array_any(self::records($contributes), fn (array $record): bool => array_any(self::list($record['sections'] ?? null), fn (array $section): bool => ($section['preview'] ?? null) === $page));

        return $drawn ? PluginPermissions::name($code, $area['permission']) : null;
    }

    /**
     * Every field of the settings and of the area's records, a repeater's own after it.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array{form: string, key: string, name: string, field: array<array-key, mixed>}>
     */
    private static function fields(array $contributes): array
    {
        $forms = [[self::SETTINGS, self::list($contributes['settings'] ?? null)]];

        foreach (self::records($contributes) as $record) {
            foreach (self::list($record['sections'] ?? null) as $section) {
                $forms[] = [is_string($record['id'] ?? null) ? $record['id'] : '', self::list($section['fields'] ?? null)];
            }
        }

        $fields = [];

        foreach ($forms as [$form, $declared]) {
            foreach ($declared as $field) {
                $key = is_string($field['key'] ?? null) ? $field['key'] : '';
                $fields[] = ['form' => $form, 'key' => $key, 'name' => $key, 'field' => $field];

                foreach (self::list($field['fields'] ?? null) as $sub) {
                    $name = is_string($sub['key'] ?? null) ? $sub['key'] : '';
                    $fields[] = ['form' => $form, 'key' => "{$key}.{$name}", 'name' => $name, 'field' => $sub];
                }
            }
        }

        return $fields;
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    private static function layoutErrors(string $key, array $field, array $contributes): array
    {
        $layout = $field['layout'];
        $type = $field['type'] ?? null;

        if (! is_array($layout) || ($layout !== [] && array_is_list($layout))) {
            return [__('The field :key’s layout must be an object, such as {"width": "half"}.', ['key' => $key])];
        }

        $errors = [];

        foreach (array_diff(array_map(strval(...), array_keys($layout)), ['width', 'look', 'pictures', 'help', 'above', 'button', 'control']) as $unknown) {
            $errors[] = __('The field :key’s layout can’t have :unknown.', ['key' => $key, 'unknown' => $unknown]);
        }

        if (array_key_exists('width', $layout) && ! in_array($layout['width'], self::WIDTHS, true)) {
            $errors[] = __('The field :key’s width must be half or third; leave it out for the whole row.', ['key' => $key]);
        }

        if (array_key_exists('help', $layout) && ! self::text($layout['help'], self::LONGEST_HELP)) {
            $errors[] = __('The field :key’s help must be text of 1 to :most characters.', ['key' => $key, 'most' => self::LONGEST_HELP]);
        }

        if (array_key_exists('button', $layout) && (! is_array($layout['button']) || array_keys($layout['button']) !== ['label'] || ! self::text($layout['button']['label'], 30))) {
            $errors[] = __('The field :key’s button needs a label of 1 to 30 characters, and nothing else.', ['key' => $key]);
        }

        // A repeater draws its own items: the rest belongs on the fields inside it.
        if ($type === 'repeater' && array_diff(array_keys($layout), ['above']) !== []) {
            $errors[] = __('The repeater :key’s layout can only have above; give the rest to its fields.', ['key' => $key]);
        }

        array_push($errors, ...self::lookErrors($key, $field, $layout), ...self::aboveErrors($key, $layout));

        if (array_key_exists('control', $layout)) {
            if (! in_array($type, self::OWN_CONTROLS, true) || array_key_exists('look', $layout)) {
                $errors[] = __('The field :key can’t have a control of the plugin’s own: not with a look, nor for a secret, code, switches or a repeater.', ['key' => $key]);
            }

            if (! self::isPage($layout['control'], 'form-field', $contributes)) {
                $errors[] = __('The field :key’s control must name one of the plugin’s pages whose place is form-field.', ['key' => $key]);
            }
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  array<array-key, mixed>  $layout
     *
     * @return list<string>
     */
    private static function lookErrors(string $key, array $field, array $layout): array
    {
        $look = $layout['look'] ?? null;
        $type = $field['type'] ?? null;
        $options = is_array($field['options'] ?? null) ? array_map(strval(...), array_keys($field['options'])) : [];
        $errors = [];

        if (array_key_exists('look', $layout) && ! in_array($look, self::LOOKS, true)) {
            $errors[] = __('The field :key’s look must be buttons, pictures or slider.', ['key' => $key]);
        }

        if (in_array($look, ['buttons', 'pictures'], true) && ($type !== 'select' || $options === [])) {
            $errors[] = __('The field :key looks like :look, which only a select with its own options can.', ['key' => $key, 'look' => $look]);
        }

        if ($look === 'slider' && ($type !== 'number' || ! is_int($field['min'] ?? null) || ! is_int($field['max'] ?? null) || $field['min'] >= $field['max'])) {
            $errors[] = __('The field :key looks like a slider, which only a number with a min and a larger max can.', ['key' => $key]);
        }

        $pictures = $layout['pictures'] ?? null;

        if ($look !== 'pictures' && $pictures !== null) {
            $errors[] = __('The field :key has pictures, which only the look pictures shows.', ['key' => $key]);
        }

        if ($look === 'pictures') {
            $named = is_array($pictures) ? array_map(strval(...), array_keys($pictures)) : [];

            if (array_diff($options, $named) !== [] || array_diff($named, $options) !== [] || ! array_all($pictures ?? [], self::isPicture(...))) {
                $errors[] = __('The field :key needs a picture for each of its options, and for nothing else: a .png, .jpg, .webp or .svg inside the plugin.', ['key' => $key]);
            }
        }

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $layout
     *
     * @return list<string>
     */
    private static function aboveErrors(string $key, array $layout): array
    {
        if (! array_key_exists('above', $layout)) {
            return [];
        }

        $above = $layout['above'];

        if (! is_array($above) || ! array_is_list($above) || $above === [] || count($above) > self::MOST_ABOVE) {
            return [__('What stands above the field :key must be a list of 1 to :most things.', ['key' => $key, 'most' => self::MOST_ABOVE])];
        }

        foreach ($above as $thing) {
            $thing = is_array($thing) ? $thing : [];
            $allowed = match ($thing['kind'] ?? null) {
                'heading' => ['kind', 'label', 'text'],
                'note' => ['kind', 'text'],
                'line' => ['kind'],
                'picture' => ['kind', 'image', 'alt'],
                default => [],
            };
            $right = $allowed !== [] && array_diff(array_keys($thing), $allowed) === [] && match ($thing['kind']) {
                'heading' => self::text($thing['label'] ?? null, 60) && (! array_key_exists('text', $thing) || self::text($thing['text'], 300)),
                'note' => self::text($thing['text'] ?? null, 300),
                'picture' => self::isPicture($thing['image'] ?? null) && self::text($thing['alt'] ?? null, 160),
                default => true,
            };

            if (! $right) {
                return [__('Above the field :key may stand a heading with a label and maybe a text, a note with a text, a line, or a picture with an image and an alt.', ['key' => $key])];
            }
        }

        return [];
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    private static function previewErrors(array $section, array $contributes): array
    {
        return ! array_key_exists('preview', $section) || self::isPage($section['preview'], 'form-preview', $contributes)
            ? []
            : [__('The section :id’s preview must name one of the plugin’s pages whose place is form-preview.', ['id' => is_string($section['id'] ?? null) ? $section['id'] : ''])];
    }

    /**
     * @param  array<array-key, mixed>  $contributes
     */
    private static function isPage(mixed $id, string $place, array $contributes): bool
    {
        return is_string($id) && array_any(self::list($contributes['pages'] ?? null), fn (array $page): bool => ($page['id'] ?? null) === $id && ($page['place'] ?? null) === $place);
    }

    private static function isPicture(mixed $path): bool
    {
        return is_string($path) && preg_match(PackagePictures::ICON, $path) === 1;
    }

    private static function text(mixed $value, int $most): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= $most;
    }

    /**
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array<array-key, mixed>>
     */
    private static function records(array $contributes): array
    {
        return self::list(is_array($contributes['area'] ?? null) ? ($contributes['area']['records'] ?? null) : null);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
