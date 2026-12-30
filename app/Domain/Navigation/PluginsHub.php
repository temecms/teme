<?php

/**
 * Plugins as a hub (issue 1758): each plugin's own page under the one menu
 * entry, for the command palette, the breadcrumb's switcher and a person's
 * pins. The entry shows for whoever manages plugins, and for anyone who may
 * open at least one.
 *
 * @package Teme
 * @since   4.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Navigation;

use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\PluginAccess;
use App\Models\User;

final readonly class PluginsHub implements NavHub
{
    public function firstHrefFor(User $user): ?string
    {
        return $user->can(PluginAccess::MANAGE) || $this->pagesFor($user) !== [] ? route('plugins.index', [], false) : null;
    }

    /**
     * Each plugin this person may open, with its tabs and shortcuts.
     *
     * @return list<array{key: string, label: string, icon: string, picture: string|null, description: string, href: string, fits: string, everyone: bool, listed: list<array{key: string, label: string, href: string}>, tabs: list<array{key: string, label: string, href: string, external: bool}>}>
     */
    public function pagesFor(User $user): array
    {
        // Resolved here: the plugins fill what it reads after this hub is registered.
        return array_map(fn (array $home): array => [
            'key' => $home['key'],
            'label' => $home['label'],
            'icon' => $home['icon'],
            'picture' => $home['picture'],
            'description' => $home['description'],
            'href' => $home['href'],
            // Where it stands in the menu, and the pages listed under it there (issue 1794).
            'fits' => $home['fits'],
            'everyone' => $home['everyone'],
            'listed' => array_map(fn (array $tab): array => ['key' => "{$home['key']}.{$tab['id']}", 'label' => $tab['label'], 'href' => $tab['href']], $home['tabs']),
            'tabs' => [
                ...array_map(fn (array $tab): array => ['key' => "{$home['key']}.{$tab['id']}", 'label' => $tab['label'], 'href' => $tab['href'], 'external' => false], $home['tabs']),
                ...array_map(fn (array $link): array => ['key' => $link['key'], 'label' => $link['label'], 'href' => $link['href'], 'external' => $link['external']], $home['shortcuts']),
            ],
        ], app(PluginHomes::class)->forUser($user));
    }
}
