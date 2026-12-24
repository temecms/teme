<?php

/**
 * The people the site's published items credit, with what their author pages
 * show, for a plugin granted people.read.
 *
 * @package Teme
 * @since   1.36.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

use InvalidArgumentException;

/**
 * The people the site's published items credit, with what their author pages
 * show. Given beside PeopleReader to the same plugins. PeopleReader lists
 * who may write, published or not; this lists who has.
 *
 * @since 1.36.0
 */
interface WriterProfiles
{
    /**
     * One page of them, in an order that doesn't change as they publish.
     *
     * @param  string|null  $after  the cursor WriterProfilePage gave; null for the first page
     * @param  int  $limit  1 to 200
     *
     * @throws InvalidArgumentException for a cursor this reader didn't give, or a limit outside 1 to 200
     *
     * @since 1.36.0
     */
    public function profiles(?string $after = null, int $limit = 100): WriterProfilePage;
}
