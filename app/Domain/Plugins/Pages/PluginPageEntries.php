<?php

/**
 * The menu entries and hub cards for a plugin's own admin pages (issue 821), placed as the
 * manifest says: a content page in the Content menu, a tools page on the Tools hub, a settings
 * page on the Settings hub. Each shows only to a person allowed its permission, and only
 * while its plugin runs.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Navigation\NavEntry;
use App\Domain\Navigation\NavSection;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Models\User;

final readonly class PluginPageEntries
{
    /** Where a plugin's content pages sort in the Content section: after core's entries. */
    public const int ORDER = 900;

    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private PluginPages $pages,
    ) {}

    /**
     * The content pages, as menu entries for the Content section.
     *
     * @return list<NavEntry>
     */
    public function navEntries(): array
    {
        $entries = [];

        foreach ($this->placed('content') as $index => $page) {
            $entries[] = new NavEntry(
                key: "plugin-page.{$page['code']}.{$page['id']}",
                label: $page['label'],
                icon: $page['icon'],
                section: NavSection::Content,
                order: self::ORDER + $index,
                route: 'plugins.page',
                routeParameters: ['code' => $page['code'], 'page' => $page['id']],
                ability: $page['permission'],
                pluginLabel: $page['pluginLabel'],
                owner: $page['name'],
            );
        }

        return $entries;
    }

    /**
     * The cards for a hub (tools or settings) this person may open, each with its key, label,
     * address, icon and the plugin's label.
     *
     * @return list<array{key: string, label: string, icon: string, description: string, href: string, external: bool, plugin: string}>
     */
    public function hubCards(string $place, User $user): array
    {
        $cards = [];

        foreach ($this->placed($place) as $page) {
            if (! $user->can($page['permission'])) {
                continue;
            }

            $cards[] = [
                'key' => "plugin-page.{$page['code']}.{$page['id']}",
                'label' => $page['label'],
                'icon' => $page['icon'],
                'description' => $page['pluginLabel'],
                'href' => '/admin/plugin/'.$page['code'].'/page/'.$page['id'],
                'external' => false,
                'plugin' => $page['pluginLabel'],
            ];
        }

        return $cards;
    }

    /**
     * The declared pages placed in one menu section, of the enabled plugins that run.
     *
     * @return list<array{code: string, name: string, pluginLabel: string, id: string, label: string, icon: string, permission: string}>
     */
    private function placed(string $place): array
    {
        $placed = [];

        foreach ($this->records->enabled() as $record) {
            $code = (string) $record->code;
            $name = (string) $record->name;
            $manifest = $this->registry->all()[$name]->manifest ?? null;

            if ($manifest === null || $this->pages->running($code) === null) {
                continue;
            }

            foreach (DeclaredPages::entries($manifest->contributes()) as $declared) {
                if ($declared['place'] !== $place) {
                    continue;
                }

                $placed[] = [
                    'code' => $code,
                    'name' => $name,
                    'pluginLabel' => $manifest->label(),
                    'id' => $declared['id'],
                    'label' => $declared['label'],
                    'icon' => $declared['icon'],
                    'permission' => $declared['permission'] ?? PluginAccess::MANAGE,
                ];
            }
        }

        return $placed;
    }
}
