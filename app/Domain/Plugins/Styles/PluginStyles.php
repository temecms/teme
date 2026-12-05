<?php

/**
 * The stylesheets a public page links for the plugin outputs it drew: each recorded
 * output whose enabled plugin declares a stylesheet for it under contributes.styles.
 * Core serves each sheet itself at its route, with the sheet's content hash as its
 * version, so a changed file gets a new address.
 *
 * @package Teme
 * @since   1.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Styles;

use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Scripts\DeclaredScripts;
use App\Domain\Themes\ActiveTheme;
use Illuminate\Support\Facades\Cache;

final class PluginStyles
{
    public function __construct(
        private readonly PluginStyleUsage $usage,
        private readonly PluginRecords $records,
        private readonly PluginRegistry $registry,
        private readonly ActiveTheme $theme,
        private readonly PluginStylesheet $sheets,
    ) {}

    /**
     * Each stylesheet to link, as its key (`code:output`) and its address with its version,
     * in the order the outputs were drawn, those drawn only in a region that waits for a width
     * after, so it is styled the moment it fills; none when nothing drawn has a sheet that can be served.
     *
     * @return list<array{key: string, href: string}>
     */
    public function links(): array
    {
        $codes = [];

        foreach ($this->records->enabled() as $record) {
            $codes[(string) $record->code] = (string) $record->name;
        }

        $switchedOff = $this->theme->get()?->manifest?->pluginStylesOff() ?? [];
        $links = [];

        $linked = [];

        foreach ([...$this->usage->entries(), ...$this->usage->waiting()] as $entry) {
            $name = $codes[$entry['code']] ?? null;
            $manifest = $name === null ? null : ($this->registry->all()[$name]->manifest ?? null);

            if ($manifest === null) {
                continue;
            }

            foreach (DeclaredStyles::entries($manifest->contributes()) as $style) {
                if (! DeclaredScripts::covers($style['output'], $entry['output'])) {
                    continue;
                }

                $key = $entry['code'].':'.$style['output'];

                if (in_array($key, $switchedOff, true) || in_array($key, $linked, true)) {
                    continue;
                }

                $hash = $this->servedHash($name, $manifest->version(), $entry['code'], $style['file']);

                if ($hash !== null) {
                    $linked[] = $key;
                    $links[] = [
                        'key' => $key,
                        'href' => route('teme.plugins.styles', ['code' => $entry['code'], 'file' => $style['file']]).'?v='.$hash,
                    ];
                }
            }
        }

        return $links;
    }

    /**
     * The hash of a declared sheet Teme serves, or null when it is refused. Cached per plugin,
     * version and file, since a version's package doesn't change.
     */
    private function servedHash(string $name, string $version, string $code, string $file): ?string
    {
        $key = 'plugin-styles-link:'.$name.':'.$version.':'.$file;
        $hash = Cache::get($key);

        if (! is_string($hash)) {
            // Only a sheet Teme serves is remembered; a missing package is asked again on the next page.
            $hash = $this->sheets->hash($code, $file);

            if ($hash !== null) {
                Cache::forever($key, $hash);
            }
        }

        return $hash;
    }
}
