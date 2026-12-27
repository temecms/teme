<?php

/**
 * Finds the enabled plugins that declare an area (docs/plans/plugin-sockets-2.md,
 * A2), read from their records and manifests each time, and the data
 * behind each while it runs in this process. Holds nothing itself.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Area;

use App\Domain\Plugins\Consent;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\SettingsRegistry;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Throwable;

final readonly class PluginAreas
{
    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private LoadedPlugins $loaded,
        private SettingsRegistry $settings,
    ) {}

    /**
     * Every enabled plugin with an area, in the order they were enabled.
     *
     * @return list<AreaPlugin>
     */
    public function all(): array
    {
        $records = $this->records->enabled();
        usort($records, fn ($a, $b): int => [$a->enabled_at?->getTimestamp() ?? 0, $a->name] <=> [$b->enabled_at?->getTimestamp() ?? 0, $b->name]);
        $found = [];

        foreach ($records as $record) {
            $plugin = $this->read($record->name, $record->code);

            if ($plugin !== null) {
                $found[] = $plugin;
            }
        }

        return $found;
    }

    /**
     * The enabled plugin with this code and an area, or null.
     */
    public function find(string $code): ?AreaPlugin
    {
        foreach ($this->records->enabled() as $record) {
            if ($record->code === $code) {
                return $this->read($record->name, $record->code);
            }
        }

        return null;
    }

    /**
     * Whether this enabled plugin has a settings group, which is the
     * Settings tab of its one page (PluginHomes).
     */
    public function hasSettingsTab(string $code): bool
    {
        return array_any($this->records->enabled(), fn ($record): bool => $record->code === $code) && $this->settings->find("plugin.{$code}") !== null;
    }

    /**
     * Whether this enabled plugin's installed version asks for more than was
     * agreed to: it doesn't run until somebody agrees, so its pages have
     * nothing to draw from (issue 1859).
     *
     * @since 4.10.0
     */
    public function awaitsConsent(string $code): bool
    {
        $record = array_find($this->records->enabled(), fn ($record): bool => $record->code === $code);
        $manifest = $record === null ? null : $this->registry->find($record->name)?->manifest;

        return $record !== null && $manifest !== null && ! Consent::covers($record->consent, $manifest);
    }

    private function read(string $name, string $code): ?AreaPlugin
    {
        $found = $this->registry->find($name);
        $manifest = $found instanceof FoundPlugin ? $found->manifest : null;
        $area = $manifest?->contributes()['area'] ?? null;

        if ($manifest === null || ! is_array($area)) {
            return null;
        }

        return new AreaPlugin($name, $code, AreaWords::text($code, $manifest->label()), DeclaredArea::from($area), function () use ($name): ?PluginArea {
            $running = $this->loaded->running()[$name] ?? null;

            try {
                return $running instanceof HasPluginArea ? $running->pluginArea() : null;
            } catch (Throwable) {
                // A plugin that can't hand over its area shows each block's failure line.
                return null;
            }
        });
    }
}
