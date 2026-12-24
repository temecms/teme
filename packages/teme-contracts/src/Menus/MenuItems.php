<?php

/**
 * Asked when a page draws a menu, with its items: a listener returns the items
 * to draw.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Menus;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Transform;

/**
 * Asked when a page draws a menu, with its items: a listener returns the items
 * to draw, so it may add, change, move or leave out any. The page is kept in
 * the page cache, so every reader gets the same menu: never decide by who is
 * reading. At most three levels and 200 items; an item outside the rules of
 * MenuItem is left out. Needs pages.insert.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'pages.insert')]
final readonly class MenuItems implements Transform
{
    /**
     * @param  string  $menu  the menu's handle
     * @param  list<MenuItem>  $items  the menu's items, as its editor arranged them
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $menu,
        public array $items,
    ) {}

    /** @since 1.34.0 */
    public static function valueType(): string
    {
        return 'list';
    }

    /** @since 1.34.0 */
    public function value(): mixed
    {
        return $this->items;
    }
}
