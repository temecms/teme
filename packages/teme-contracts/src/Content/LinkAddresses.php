<?php

/**
 * Where a link by ID in a document leads a reader, for a plugin granted
 * content.read.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use InvalidArgumentException;

/**
 * Where a link by ID in a document leads a reader, for a plugin granted
 * content.read: to an item, a term, a person or a file, by the rules the
 * site's own pages follow.
 *
 * @since 1.42.0
 */
interface LinkAddresses
{
    /**
     * The absolute address of each link, by the link as the document stores
     * it (`teme:content/…`, `teme:term/…`, `teme:user/…`, `teme:media/…`);
     * null for one that leads nowhere a reader may go, or isn't such a link.
     * Made as you ask: ask again rather than keep them.
     *
     * @param  list<string>  $links  at most 500
     *
     * @return array<string, string|null>
     *
     * @throws InvalidArgumentException for more than 500 links
     *
     * @since 1.42.0
     */
    public function of(array $links): array;
}
