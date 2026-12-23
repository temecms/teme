<?php

/**
 * How many published items one item links to, and how many link to it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * How many published items one item links to, and how many link to it, as
 * ItemLinksReader counts them.
 *
 * @since next
 */
final readonly class ItemLinkCounts
{
    /**
     * @param  int  $out  the items it links to
     * @param  int  $in  the items that link to it: 0 for one nothing leads to
     *
     * @since next
     */
    public function __construct(
        public int $out,
        public int $in,
    ) {}
}
