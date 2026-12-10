<?php

/**
 * What the Uninstall dialog shows for one plugin: what its uninstall would
 * remove in groups with counts, what stays and why, and what still depends
 * on it, each with where to go. Reads only; removes nothing.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Uninstall\PluginInventory;

/**
 * @phpstan-type Line array{label: string, count: int, names: list<string>}
 * @phpstan-type Preview array{plugin: array{name: string, code: string, label: string}, enabled: bool, canUninstall: bool, groups: list<array{key: string, title: string, lines: list<Line>}>, stays: list<string>, blockers: list<array{text: string, href: string}>}
 */
final readonly class UninstallPreview
{
    public function __construct(
        private PluginInventory $inventory,
        private PluginRegistry $registry,
    ) {}

    /**
     * Returns the dialog's data, or null when no plugin has this code.
     *
     * @return Preview|null
     *
     * @since 1.23.0
     */
    public function for(string $code): ?array
    {
        $record = PluginRecord::query()->where('code', $code)->first();

        if ($record === null) {
            return null;
        }

        $found = $this->registry->find($record->name);
        $manifest = $found?->manifest;
        $enabled = $record->state === PluginRecord::ENABLED && $manifest !== null;
        $brought = $this->inventory->of($record);
        $permissions = $manifest === null ? 0 : count(PluginPermissions::declared($manifest));

        $blockers = array_map(
            fn (array $dependent): array => ['text' => $dependent['text'], 'href' => route($dependent['route'], $dependent['params'], absolute: false)],
            $this->inventory->dependents($record),
        );

        return [
            'plugin' => ['name' => $record->name, 'code' => $record->code, 'label' => $manifest?->label() ?? $record->name],
            'enabled' => $enabled,
            'canUninstall' => ! $enabled && $blockers === [],
            'groups' => [
                ['key' => 'data', 'title' => __('Its own tables and data'), 'lines' => [
                    $this->line(__('Tables'), count($brought['tables']), $brought['tables']),
                    $this->line(__('Its own values on items'), $brought['values']),
                ]],
                ['key' => 'added', 'title' => __('What it added'), 'lines' => [
                    $this->line(__('Saved settings'), $brought['settings'] ? 1 : 0),
                    $this->line(__('Stored secrets'), $brought['secrets']),
                    $this->line(__('Permissions'), $permissions),
                    $this->line(__('Approved scripts'), $brought['scripts']),
                    $this->line(__('Allowed websites'), $brought['websites']),
                    $this->line(__('Request gate rules'), $brought['gateRules'] ? 1 : 0),
                    $this->line(__('Security log notes'), $brought['securityNotes']),
                ]],
                ['key' => 'derived', 'title' => __('Derived things'), 'lines' => [
                    $this->line(__('Cached pages that used it'), 1),
                ]],
            ],
            'stays' => $this->stays($brought),
            'blockers' => $blockers,
        ];
    }

    /**
     * What an uninstall leaves, each with its reason.
     *
     * @param  array{types: list<string>, taxonomies: list<string>, fields: list<string>}  $brought
     *
     * @return list<string>
     */
    private function stays(array $brought): array
    {
        $stays = [
            __('The security log entries it wrote to the log stay: the log is a record, and what happened stays in it.'),
            __('Redirects it added stay: they keep old addresses working.'),
        ];

        $kept = array_merge($brought['types'], $brought['taxonomies'], $brought['fields']);

        if ($kept !== []) {
            $stays[] = __('Content types, taxonomies and fields it owned (:names) stay as the site’s own.', ['names' => implode(', ', $kept)]);
        }

        return $stays;
    }

    /**
     * @param  list<string>  $names
     *
     * @return Line
     */
    private function line(string $label, int $count, array $names = []): array
    {
        return ['label' => $label, 'count' => $count, 'names' => $names];
    }
}
