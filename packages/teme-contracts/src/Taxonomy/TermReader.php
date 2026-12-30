<?php

/**
 * Reads the site's categories, tags and other terms, for a plugin granted
 * content.read.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Taxonomy;

use InvalidArgumentException;

/**
 * Reads the site's categories, tags and other terms, for a plugin granted
 * content.read: names and slugs any reader sees. Changing them is
 * TermWriter's. Never needs a person.
 *
 * @since 1.42.0
 */
interface TermReader
{
    /**
     * These terms, by ID; one that is gone is left out.
     *
     * @param  list<string>  $ids  at most 500
     *
     * @return array<string, TermRef>
     *
     * @throws InvalidArgumentException for more than 500 IDs
     *
     * @since 1.42.0
     */
    public function byId(array $ids): array;

    /**
     * A taxonomy's terms, in the order of their IDs. To read on, pass the
     * last ID as $after, until a page comes back shorter than the limit.
     *
     * @param  string  $taxonomy  the taxonomy's key, such as category or tag
     * @param  int  $limit  1 to 500
     *
     * @return list<TermRef>
     *
     * @throws InvalidArgumentException for a taxonomy the site doesn't have, or a limit outside its bounds
     *
     * @since 1.42.0
     */
    public function in(string $taxonomy, ?string $after = null, int $limit = 100): array;
}
