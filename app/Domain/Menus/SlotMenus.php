<?php

/**
 * The active theme's navigation slots for one page, each with its label and
 * the tree of the menu shown there, or null when none is: built once, on
 * first use, for the navigation component and the `$navigation` composer
 * both. It is scoped to a request, and start() empties it for each page, as
 * one application may serve several (B-227).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Menus;

use App\Domain\Menus\Models\Navigation;
use App\Domain\Site\PagePlace;
use App\Domain\Themes\ActiveTheme;

/**
 * @phpstan-import-type DrawnItem from NavigationTree
 */
final class SlotMenus
{
    private string $path = '';

    /** The view model of the page being drawn; null for a view that isn't a page. */
    private ?object $page = null;

    /** @var array<string, array{label: string, tree: list<DrawnItem>|null}>|null */
    private ?array $slots = null;

    /** @var array<string, int> How many times each slot's menu has been drawn on this page. */
    private array $drawn = [];

    public function __construct(
        private readonly ActiveTheme $active,
        private readonly ThemeSlotSettings $settings,
        private readonly PluginMenuItems $plugins,
        private readonly PagePlace $place,
    ) {}

    /**
     * Empties it for a page about to be drawn, whose request path marks the current item.
     */
    public function start(string $path): void
    {
        $this->path = $path;
        $this->page = null;
        $this->slots = null;
        $this->drawn = [];
    }

    /**
     * Says which page it is, before the first view of it is drawn: the items it is inside are found from it.
     *
     * @since 5.0.0
     */
    public function page(object $page): void
    {
        $this->page = $page;
        $this->slots = null;
    }

    /**
     * A name for one drawing of this slot's menu that no other drawing on
     * the page shares, which its headings' lists build their ids from:
     * `teme-menu-primary_1`, then `teme-menu-primary_2` where a theme draws
     * the slot twice, as the default theme's header does. A slot's slug
     * has no `_`, so no two names meet.
     */
    public function nextId(string $slot): string
    {
        $count = $this->drawn[$slot] = ($this->drawn[$slot] ?? 0) + 1;

        return "teme-menu-{$slot}_{$count}";
    }

    /**
     * Every slot the active theme declares, in its manifest's order, with
     * its label and its menu's tree, or null when it has none; empty with no
     * usable theme.
     *
     * @return array<string, array{label: string, tree: list<DrawnItem>|null}>
     */
    public function all(): array
    {
        if ($this->slots !== null) {
            return $this->slots;
        }

        $theme = $this->active->get();
        $labels = $theme?->manifest?->navigations() ?? [];

        if ($theme === null || $labels === []) {
            return $this->slots = [];
        }

        $bound = $this->settings->bound($theme);
        $menus = Navigation::query()->whereIn('id', array_values(array_filter($bound)))->get()->keyBy('id');
        $trees = [];
        $slots = [];
        $above = $menus->isEmpty() ? [] : $this->above();

        foreach ($labels as $slot => $label) {
            $menu = $bound[$slot] === null ? null : $menus->get($bound[$slot]);

            // A menu shown in two slots is built once.
            $slots[$slot] = [
                'label' => $label,
                'tree' => $menu === null ? null : ($trees[$menu->id] ??= NavigationTree::inside($this->plugins->for((string) $menu->handle, NavigationTree::for($menu, $this->path), $this->path), $above)),
            ];
        }

        return $this->slots = $slots;
    }

    /**
     * The addresses the page is under, as NavigationTree::inside() compares
     * them: decoded, with no slash at the end. A listing's later page is
     * under its first, whichever listing it is.
     *
     * @return list<string>
     */
    private function above(): array
    {
        $first = preg_match('~^(.+)/page/[0-9]+/?$~', $this->path, $found) === 1 ? [$found[1]] : [];

        return array_map(fn (string $address): string => rtrim(rawurldecode($address), '/'), [...$first, ...$this->place->above($this->page)]);
    }

    /**
     * A menu drawn outside a slot, as a theme's own menu setting is, with the items the page is inside marked as a slot's are.
     *
     * @return list<DrawnItem>
     *
     * @since 5.0.0
     */
    public function drawn(Navigation $menu): array
    {
        return NavigationTree::inside(NavigationTree::for($menu, $this->path), $this->above());
    }

    /**
     * One slot, or null when the active theme doesn't declare it.
     *
     * @return array{label: string, tree: list<DrawnItem>|null}|null
     */
    public function slot(string $slot): ?array
    {
        return $this->all()[$slot] ?? null;
    }
}
