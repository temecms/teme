<?php

/**
 * Where a just-enabled plugin's parts appear in the admin: fixed
 * translatable phrases from its contributions, for the enable toast.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Pages\DeclaredPages;
use Illuminate\Support\Arr;

final readonly class PluginPlaces
{
    public function __construct(private PluginRegistry $registry) {}

    /**
     * The places clause for the enable toast: where the plugin's parts sit,
     * or that it runs in the background when nothing opens for a person.
     */
    public function sentence(string $name): string
    {
        $found = $this->registry->find($name);
        $manifest = $found?->manifest;

        if ($manifest === null) {
            return __('it runs in the background; there is nothing to open');
        }

        $contributes = $manifest->contributes();
        $parts = [];

        $filled = fn (string $key): bool => is_array($contributes[$key] ?? null) && $contributes[$key] !== [];
        $drawn = array_any(DeclaredPages::entries($contributes), fn (array $page): bool => in_array($page['place'], DeclaredPages::MENU, true));

        // Everything it opens is on its one page (PluginHomes).
        if ($filled('area') || $filled('settings') || $filled('admin') || $drawn) {
            $parts[] = __('press Open on its row for its own page');
        }

        $panels = array_values(array_filter(
            is_array($contributes['editorPanels'] ?? null) ? $contributes['editorPanels'] : [],
            is_array(...),
        ));

        if ($panels !== []) {
            $labels = array_values(array_filter(array_map(
                fn (array $panel): string => is_string($panel['label'] ?? null) ? AreaWords::text($found->code, $panel['label']) : '',
                $panels,
            )));

            $parts[] = count($labels) === 1
                ? __('it adds a :label panel to the editor', ['label' => $labels[0]])
                : __('it adds panels to the editor');
        }

        if ($parts === []) {
            return __('it runs in the background; there is nothing to open');
        }

        return Arr::join($parts, ', ', ' '.__('and').' ');
    }
}
