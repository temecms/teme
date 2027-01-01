<?php

/**
 * A menu's tree as plugins listening for MenuItems leave it (issue 1362):
 * the items are handed over as plain values, and what comes back is held to
 * a menu's own rules, so a plugin's item can be no worse than one a person
 * added.
 *
 * @package Teme
 * @since   2.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Menus;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Hooks\AskPlugins;
use App\Domain\Menus\Operations\SaveNavigationItems;
use App\Domain\Site\Icons;
use App\Domain\Site\ViewModels\TermLink;
use Teme\Contracts\Menus\MenuItem;
use Teme\Contracts\Menus\MenuItems;

final class PluginMenuItems
{
    /** The longest label and address kept, in characters. */
    private const int MOST_LABEL = 200;

    private const int MOST_ADDRESS = 2048;

    /** How many items of the menu being read are kept so far. */
    private int $kept = 0;

    /** @var array<string, array{network: string|null, term: TermLink|null}> the addresses the menu being asked about holds itself, each with what Teme knows of it and a plugin isn't given, kept for the item that comes back (issue 2025) */
    private array $own = [];

    public function __construct(private readonly AskPlugins $plugins, private readonly Icons $icons) {}

    /**
     * The tree to draw: the one given, when no plugin listens.
     *
     * @param  list<array<string, mixed>>  $tree  as NavigationTree::for() answers it
     * @param  string  $path  the page's own path, which marks the current item
     *
     * @return list<array<string, mixed>>
     */
    public function for(string $menu, array $tree, string $path): array
    {
        // Tagged before any plugin is asked: one enabled or disabled later purges the page too.
        app(RenderRecord::class)->tag(PageTags::INSERTIONS);

        if (! $this->plugins->wants(MenuItems::class)) {
            return $tree;
        }

        $this->own = [];
        $items = array_map($this->handed(...), $tree);
        $given = $this->plugins->changed(new MenuItems($menu, $items));
        $this->kept = 0;

        return $this->read(is_array($given) ? $given : $items, 1, rawurldecode($path));
    }

    /**
     * One drawn item as a plugin is given it.
     *
     * @param  array<string, mixed>  $item
     */
    private function handed(array $item): MenuItem
    {
        $url = is_string($item['url'] ?? null) ? $item['url'] : null;

        if ($url !== null) {
            $this->own[$url] = [
                'network' => is_string($item['network'] ?? null) ? $item['network'] : null,
                'term' => ($item['term'] ?? null) instanceof TermLink ? $item['term'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $children */
        $children = $item['children'];

        return new MenuItem((string) $item['label'], $url, (bool) $item['opensNewTab'], array_map($this->handed(...), $children), (bool) $item['current'], is_string($item['description'] ?? null) ? $item['description'] : null, is_string($item['icon'] ?? null) ? $item['icon'] : null);
    }

    /**
     * The items a plugin gave, each by a menu's rules; one outside them is left out.
     *
     * @param  array<mixed>  $items
     *
     * @return list<array<string, mixed>>
     */
    private function read(array $items, int $level, string $path): array
    {
        $read = [];

        foreach ($level > SaveNavigationItems::MAX_DEPTH ? [] : $items as $item) {
            if (! $item instanceof MenuItem || trim($item->label) === '' || mb_strlen($item->label) > self::MOST_LABEL || $this->kept >= SaveNavigationItems::MAX_ITEMS) {
                continue;
            }

            // An address the site's own menu holds is never the reason an item goes (issue 1518).
            if ($item->url !== null && ! isset($this->own[$item->url]) && ! self::address($item->url)) {
                continue;
            }

            $this->kept++;
            $children = $this->read($item->children, $level + 1, $path);

            // A heading only opens the items under it, so one with none is nothing.
            if ($item->url === null && $children === []) {
                $this->kept--;

                continue;
            }

            $read[] = [
                'label' => trim($item->label),
                'url' => $item->url,
                'current' => $path !== '' && $item->url !== null && rawurldecode($item->url) === $path,
                'inside' => false,
                'opensNewTab' => $item->opensNewTab,
                'heading' => $item->url === null,
                'network' => $item->url === null ? null : ($this->own[$item->url]['network'] ?? null),
                'icon' => $item->icon !== null && $this->icons->has($item->icon) ? $item->icon : null,
                'description' => $item->description === null || trim($item->description) === '' ? null : mb_substr(trim($item->description), 0, self::MOST_LABEL),
                'term' => $item->url === null ? null : ($this->own[$item->url]['term'] ?? null),
                'children' => $children,
            ];
        }

        return $read;
    }

    /**
     * Whether an address may stand in a menu: one of this site's paths, a whole http or https address, or an email or phone link.
     */
    private static function address(string $url): bool
    {
        if (mb_strlen($url) > self::MOST_ADDRESS || preg_match('/[\s\x00-\x1F\\\\]/u', $url) !== 0) {
            return false;
        }

        return preg_match('#^/(?!/)#', $url) === 1 || preg_match('/^(mailto|tel):.+$/i', $url) === 1 || (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }
}
