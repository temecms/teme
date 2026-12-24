<?php

/**
 * How many published items ContentReader::published() would list for a
 * query, counted in one step instead of by walking every page.
 *
 * @package Teme
 * @since   1.36.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use InvalidArgumentException;

/**
 * How many published items ContentReader::published() would list for a
 * query, counted in one step instead of by walking every page. Given beside
 * ContentReader to the same plugins, so classes that implement
 * ContentReader keep working.
 *
 * @since 1.36.0
 */
interface PublishedCounter
{
    /**
     * The number of published, public items that match this query, ignoring
     * its cursor and limit.
     *
     * @throws InvalidArgumentException for an unknown language, or a value outside ItemQuery's bounds
     *
     * @since 1.36.0
     */
    public function countPublished(ItemQuery $query): int;
}
