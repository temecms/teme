<?php

/**
 * The ad code a plugin has saved in its code fields that may hold scripts
 * (issue 872), read for the update's one snapshot: its settings from core's
 * own rows, its area's records through the plugin, enabled or not.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Websites;

use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\Area\DeclaredArea;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Site\Insertions\InsertionCleaner;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Reads the markup saved in a plugin's code fields and the websites it
 * names, each kind's https host and the field it was saved in.
 */
final readonly class SavedAdCode
{
    /** The most pages of 100 records read for one kind of record. */
    private const int MOST_PAGES = 100;

    public function __construct(
        private PluginRegistry $registry,
        private LoadedPlugins $loaded,
        private PluginLoader $loader,
    ) {}

    /**
     * The websites the plugin's saved ad code names, each once by kind and
     * host, with the name of the first field that named it.
     *
     * @return list<array{kind: string, host: string, place: string}>
     */
    public function websites(PluginRecord $record): array
    {
        $kinds = array_flip(PluginWebsite::KINDS);
        $websites = [];

        foreach ($this->markups($record) as $field) {
            foreach (InsertionCleaner::clean($field['markup'])['origins'] as $directive => $origins) {
                $kind = $kinds[$directive] ?? null;

                foreach ($origins as $origin) {
                    $host = substr($origin, strlen('https://'));

                    if ($kind === null || ! str_starts_with($origin, 'https://') || str_contains($host, ':')) {
                        continue;
                    }

                    $websites["{$kind} {$host}"] ??= ['kind' => $kind, 'host' => $host, 'place' => mb_substr($field['name'], 0, 120)];
                }
            }
        }

        return array_values($websites);
    }

    /**
     * Each saved code field's name and markup.
     *
     * @return list<array{name: string, markup: string}>
     */
    private function markups(PluginRecord $record): array
    {
        $found = $this->registry->find($record->name);
        $manifest = $found instanceof FoundPlugin ? $found->manifest : null;

        if ($found === null || $manifest === null) {
            return [];
        }

        $markups = [];
        $settings = $manifest->contributes()['settings'] ?? [];

        if (is_array($settings) && $settings !== []) {
            $group = DeclaredSettings::group($record->code, $manifest->label(), $manifest->label(), $manifest->version(), array_values($settings));
            $stored = SettingsGroupRecord::query()->find('plugin.'.$record->code)?->overrides;
            $markups = array_values(CodeScripts::inSettings($group->settings, is_array($stored) ? $stored : []));
        }

        $area = $manifest->contributes()['area'] ?? null;

        if (! is_array($area)) {
            return $markups;
        }

        $declared = DeclaredArea::from($area);
        $data = $this->area($found, $record);

        if ($data === null) {
            return $markups;
        }

        $permissions = [];

        foreach ((array) ($manifest->contributes()['permissions'] ?? []) as $permission) {
            if (is_array($permission) && is_string($permission['id'] ?? null)) {
                $permissions[] = $permission['id'];
            }
        }

        $context = new AreaContext('', app()->getLocale(), app(SettingsReader::class)->string('general', 'timezone'), $permissions);

        foreach ($declared->records as $declaredRecord) {
            $fields = $declared->fields($declaredRecord['id']);
            $owner = AreaWords::text($record->code, (string) $declaredRecord['label']);

            for ($page = 1; $page <= self::MOST_PAGES; $page++) {
                $rows = $data->rows($declaredRecord['id'], new TableQuery($page, 100, '', [], null, 'asc'), $context)->rows;

                foreach ($rows as $row) {
                    $values = $data->values($declaredRecord['id'], $row->id, $context) ?? [];
                    array_push($markups, ...array_values(CodeScripts::inArea($owner, $fields, $values)));
                }

                if (count($rows) < 100) {
                    break;
                }
            }
        }

        return $markups;
    }

    /**
     * The plugin's area data: the running plugin's, or, for one not running
     * in this process, such as a disabled one, one built as a job builds it.
     */
    private function area(FoundPlugin $found, PluginRecord $record): ?PluginArea
    {
        $plugin = $this->loaded->running()[$record->name] ?? $this->loader->instance($found, $record);
        $data = $plugin instanceof HasPluginArea ? $plugin->pluginArea() : null;

        return $data instanceof PluginArea ? $data : null;
    }
}
