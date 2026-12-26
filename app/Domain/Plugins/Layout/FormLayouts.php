<?php

/**
 * A field's layout as the admin draws it: its words in the person's language, its
 * pictures' addresses, and the plugin's own part where one draws its control or a
 * section's preview (docs/guides/developers/plugins/form-layout.md).
 *
 * @package Teme
 * @since   4.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Layout;

use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Pages\PluginPageFiles;
use App\Domain\Plugins\Pages\PluginPages;
use Illuminate\Support\Facades\Gate;

final readonly class FormLayouts
{
    public function __construct(
        private PluginPages $pages,
        private PluginPageFiles $files,
    ) {}

    /**
     * A field's `layout` for the form, or null for a field that declares none.
     *
     * @return array{width: string|null, look: string|null, pictures: array<string, string|null>, help: string|null, above: list<array{kind: string, label: string|null, text: string|null, image: string|null, alt: string|null}>, button: string|null, control: array<string, mixed>|null}|null
     */
    public function of(string $code, mixed $layout): ?array
    {
        if (! is_array($layout) || $layout === []) {
            return null;
        }

        $words = fn (mixed $english): ?string => is_string($english) ? ManifestText::for($code)->text($english, app()->getLocale()) : null;
        $pictures = [];

        foreach (is_array($layout['pictures'] ?? null) ? $layout['pictures'] : [] as $value => $path) {
            $pictures[(string) $value] = $this->picture($code, $path);
        }

        $above = [];

        foreach (is_array($layout['above'] ?? null) ? $layout['above'] : [] as $thing) {
            if (is_array($thing) && in_array($thing['kind'] ?? null, FormLayout::KINDS, true)) {
                $above[] = [
                    'kind' => $thing['kind'],
                    'label' => $words($thing['label'] ?? null),
                    'text' => $words($thing['text'] ?? null),
                    'image' => $this->picture($code, $thing['image'] ?? null),
                    'alt' => $words($thing['alt'] ?? null),
                ];
            }
        }

        return [
            'width' => in_array($layout['width'] ?? null, FormLayout::WIDTHS, true) ? $layout['width'] : null,
            'look' => in_array($layout['look'] ?? null, FormLayout::LOOKS, true) ? $layout['look'] : null,
            'pictures' => $pictures,
            'help' => $words($layout['help'] ?? null),
            'above' => $above,
            'button' => is_array($layout['button'] ?? null) ? $words($layout['button']['label'] ?? null) : null,
            'control' => is_string($layout['control'] ?? null) ? $this->part($code, $layout['control']) : null,
        ];
    }

    /**
     * The settings form's fields, each with its layout, a repeater's own fields too.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array<string, mixed>>
     */
    public function settings(string $code, array $fields, array $contributes): array
    {
        return $this->laid($code, $fields, $contributes, '');
    }

    /**
     * The plugin's own part, as a spot is drawn, or null when this person may not
     * see it or its files are missing: Teme then draws the field its own way.
     *
     * @return array{code: string, id: string, plugin: string, label: string, icon: string, field: null, at: null, script: string, style: string|null}|null
     */
    public function part(string $code, string $page): ?array
    {
        $found = $this->pages->running($code) === null ? null : $this->pages->find($code, $page);

        if ($found === null || ! in_array($found['place'], ['form-field', 'form-preview'], true) || ! Gate::allows($found['permission'])) {
            return null;
        }

        return [
            'code' => $code,
            'id' => $found['id'],
            'plugin' => $found['pluginLabel'],
            'label' => ManifestText::for($code)->text($found['label'], app()->getLocale()),
            'icon' => $found['icon'],
            'field' => null,
            'at' => null,
            'script' => $found['script'],
            'style' => $found['style'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array<string, mixed>>
     */
    private function laid(string $code, array $fields, array $contributes, string $within): array
    {
        return array_map(function (array $field) use ($code, $contributes, $within): array {
            $key = $within.(is_string($field['key'] ?? null) ? $field['key'] : '');
            $field['layout'] = $this->of($code, FormLayout::find($contributes, FormLayout::SETTINGS, $key)['layout'] ?? null);

            if (is_array($field['fields'] ?? null)) {
                /** @var list<array<string, mixed>> $own */
                $own = $field['fields'];
                $field['fields'] = $this->laid($code, $own, $contributes, "{$key}.");
            }

            return $field;
        }, $fields);
    }

    private function picture(string $code, mixed $path): ?string
    {
        $served = is_string($path) ? $this->files->serve($code, $path) : null;

        return $served === null ? null : '/admin/_plugins/'.$code.'/'.implode('/', array_map(rawurlencode(...), explode('/', $path))).'?v='.$served['hash'];
    }
}
