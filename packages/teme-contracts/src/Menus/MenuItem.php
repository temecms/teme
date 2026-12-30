<?php

/**
 * One item of a menu, as a page draws it.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Menus;

/**
 * One item of a menu, as a page draws it.
 *
 * @since 1.34.0
 */
final readonly class MenuItem
{
    /**
     * @param  string  $label  the words shown, 1 to 200 characters of plain text
     * @param  string|null  $url  where it leads: an address on this site starting with /, or a whole http or https address; null for a heading, which only opens the items under it
     * @param  bool  $opensNewTab  whether it opens in a new tab
     * @param  list<MenuItem>  $children  the items under it
     * @param  bool  $current  whether it is the page being drawn; Teme decides this, and what a listener gives is ignored
     * @param  string|null  $description  a few words about it, for a theme to draw under its label: plain text of up to 200 characters, or null
     * @param  string|null  $icon  the name of the icon someone chose for it, for a theme to draw beside its label, such as utensils: a name in the Lucide set, or null; a name Teme has no icon for is left out
     *
     * @since 1.34.0
     * @since 1.36.0 `$description`
     * @since 1.42.0 `$icon`
     */
    public function __construct(
        public string $label,
        public ?string $url,
        public bool $opensNewTab = false,
        public array $children = [],
        public bool $current = false,
        public ?string $description = null,
        public ?string $icon = null,
    ) {}
}
