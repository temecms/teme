<?php

/**
 * How many unpublished items ContentReader::queue() would list for a query,
 * counted in one step instead of by walking every page.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use InvalidArgumentException;

/**
 * How many unpublished items ContentReader::queue() would list for a query,
 * counted in one step instead of by walking every page. Given beside
 * ContentReader to the same plugins, so classes that implement
 * ContentReader keep working.
 *
 * @since 1.11.0
 */
interface QueueCounter
{
    /**
     * The number of items the queue would list for this query and person,
     * ignoring its cursor and limit. Counts up to 10,000; a larger queue
     * reports 10,000.
     *
     * @throws ReadRefused when the person isn't the one this work acts for
     * @throws InvalidArgumentException for a value outside QueueQuery's bounds
     *
     * @since 1.11.0
     */
    public function count(QueueQuery $query, string $actingPersonId): int;
}
