<?php

/**
 * Finds one of an enabled plugin's own admin pages (issue 821) and says what the page is
 * drawn with: its label and icon, its place in the menu, its permission, and the addresses,
 * with their content hashes, of its built script and stylesheet. Null for a page the plugin
 * doesn't declare, or a plugin that isn't enabled.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;

final class PluginPages
{
    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginRegistry $registry,
        private readonly PluginPageFiles $files,
    ) {}

    /**
     * The page as the admin draws it, or null when it can't be drawn.
     *
     * @return array{name: string, pluginLabel: string, id: string, label: string, icon: string, place: string, script: string, style: string|null, permission: string|null}|null
     */
    public function find(string $code, string $page): ?array
    {
        $name = $this->nameOf($code);
        $found = $name === null ? null : ($this->registry->all()[$name] ?? null);

        if ($found === null) {
            return null;
        }

        $manifest = $found->manifest;

        foreach (DeclaredPages::entries($manifest->contributes()) as $declared) {
            if ($declared['id'] !== $page) {
                continue;
            }

            $script = $this->files->serve($code, $declared['entry']);
            $style = $declared['style'] === null ? null : $this->files->serve($code, $declared['style']);

            if ($script === null || ($declared['style'] !== null && $style === null)) {
                return null;
            }

            return [
                'name' => $name,
                'pluginLabel' => $manifest->label(),
                'id' => $declared['id'],
                'label' => $declared['label'],
                'icon' => $declared['icon'],
                'place' => $declared['place'],
                'script' => '/admin/_plugins/'.$code.'/'.$declared['entry'].'?v='.$script['hash'],
                'style' => $style === null || $declared['style'] === null ? null : '/admin/_plugins/'.$code.'/'.$declared['style'].'?v='.$style['hash'],
                'permission' => $declared['permission'],
            ];
        }

        return null;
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
