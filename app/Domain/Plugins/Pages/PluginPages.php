<?php

/**
 * Finds one of an enabled plugin's own admin pages (issue 821): what it declares, the
 * plugin that draws it, and what the page is drawn with: its label, icon, menu section,
 * permission, and the addresses, with their content hashes, of its built script and
 * stylesheet. Null for a page the plugin doesn't declare, or a plugin that isn't enabled.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Plugins\Layout\FormLayout;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use Teme\Contracts\Plugins\Plugin;

final class PluginPages
{
    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginRegistry $registry,
        private readonly PluginPageFiles $files,
        private readonly LoadedPlugins $loaded,
    ) {}

    /**
     * The page as the admin draws it, or null when it can't be drawn.
     *
     * @return array{name: string, pluginLabel: string, id: string, label: string, icon: string, place: string, script: string, style: string|null, permission: string, proposals: bool}|null
     */
    public function find(string $code, string $page): ?array
    {
        $declared = $this->declaration($code, $page);

        if ($declared === null) {
            return null;
        }

        $script = $this->files->serve($code, $declared['entry']);
        $style = $declared['style'] === null ? null : $this->files->serve($code, $declared['style']);

        if ($script === null || ($declared['style'] !== null && $style === null)) {
            return null;
        }

        return [
            'name' => $declared['name'],
            'pluginLabel' => $declared['pluginLabel'],
            'id' => $declared['id'],
            'label' => $declared['label'],
            'icon' => $declared['icon'],
            'place' => $declared['place'],
            'script' => '/admin/_plugins/'.$code.'/'.$declared['entry'].'?v='.$script['hash'],
            'style' => $style === null ? null : '/admin/_plugins/'.$code.'/'.$declared['style'].'?v='.$style['hash'],
            'permission' => $declared['permission'],
            'proposals' => $declared['proposals'],
        ];
    }

    /**
     * What an enabled plugin declares for one of its pages, without its files: the plugin's
     * name and label, the page's own words and place, and the permission a person needs,
     * which defaults to plugins.manage, or for a spot people work in to content.create. Null when the page
     * isn't declared or the plugin isn't enabled.
     *
     * @return array{name: string, pluginLabel: string, id: string, label: string, icon: string, place: string, entry: string, style: string|null, permission: string, proposals: bool}|null
     */
    public function declaration(string $code, string $page): ?array
    {
        $name = $this->nameOf($code);
        $found = $name === null ? null : ($this->registry->all()[$name] ?? null);

        if ($found === null) {
            return null;
        }

        foreach (DeclaredPages::entries($found->manifest->contributes()) as $declared) {
            if ($declared['id'] !== $page) {
                continue;
            }

            return [
                'name' => $name,
                'pluginLabel' => $found->manifest->label(),
                'id' => $declared['id'],
                'label' => $declared['label'],
                'icon' => $declared['icon'],
                'place' => $declared['place'],
                'entry' => $declared['entry'],
                'style' => $declared['style'],
                'permission' => $declared['permission'] ?? FormLayout::permission($found->manifest->contributes(), $code, $declared['id']) ?? self::permissionFor($declared['place']),
                'proposals' => $declared['proposals'],
            ];
        }

        return null;
    }

    /**
     * Whom a page is for when its manifest doesn't say: whoever manages plugins, or for a spot
     * where people work, whoever writes. A part under a Settings page or in the plugin's settings form is for whoever manages plugins.
     */
    public static function permissionFor(string $place): string
    {
        return in_array($place, DeclaredPages::SPOTS, true) && ! in_array($place, ['settings-page', 'form-field', 'form-preview'], true) ? 'content.create' : PluginAccess::MANAGE;
    }

    /**
     * The plugin instance that draws this code's pages, while it runs in this process.
     */
    public function running(string $code): ?Plugin
    {
        $name = $this->nameOf($code);

        return $name === null ? null : ($this->loaded->running()[$name] ?? null);
    }

    /**
     * The name of the enabled plugin with this code, or null when none is enabled.
     */
    private function nameOf(string $code): ?string
    {
        $name = null;

        foreach ($this->records->enabled() as $record) {
            if ((string) $record->code === $code) {
                $name = (string) $record->name;
            }
        }

        return $name;
    }
}
