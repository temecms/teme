<?php

/**
 * One item a figures provider is asked about, with every public path it has had.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

use Teme\Contracts\Content\ItemRef;

/**
 * An item and the paths its pages answer on, so a provider that reports by
 * path can map its numbers back to the item.
 *
 * @since 1.23.0
 */
final readonly class FiguresItem
{
    /**
     * @param  ItemRef  $item  the item
     * @param  list<string>  $paths  its current public paths in every language, then the paths that redirect to it, each starting with a slash and carrying no domain
     *
     * @since 1.23.0
     */
    public function __construct(
        public ItemRef $item,
        public array $paths,
    ) {}
}
