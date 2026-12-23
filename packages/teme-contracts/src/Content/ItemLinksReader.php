<?php

/**
 * Reads Teme's own record of the links between published items, given beside
 * ContentReader to a plugin granted content.read.
 *
 * @package Teme
 * @since   1.27.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use InvalidArgumentException;

/**
 * Teme's own record of which published items link to which, given beside
 * ContentReader to a plugin granted `content.read`. Only links between items
 * a visitor can open are in it, each pair once, from the published revisions;
 * a link to another site, and a link's words, are in the item's body
 * (ItemBodyReader).
 *
 * @since 1.27.0
 */
interface ItemLinksReader
{
    /**
     * The items this one links to, by ID, in the order of their IDs.
     *
     * @param  string|null  $after  the last ID of the page before, to read on; null for the first
     * @param  int  $limit  1 to 500
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException for a limit outside 1 to 500
     *
     * @since 1.27.0
     */
    public function linksFrom(string $itemId, ?string $after = null, int $limit = 100): array;

    /**
     * The items that link to this one, by ID, in the order of their IDs.
     *
     * @param  string|null  $after  the last ID of the page before, to read on; null for the first
     * @param  int  $limit  1 to 500
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException for a limit outside 1 to 500
     *
     * @since 1.27.0
     */
    public function linksTo(string $itemId, ?string $after = null, int $limit = 100): array;

    /**
     * How many items each of these links to, and how many link to it. An ID
     * that isn't an item a visitor can open is left out.
     *
     * @param  list<string>  $itemIds  at most 500
     *
     * @return array<string, ItemLinkCounts> by item ID
     *
     * @throws InvalidArgumentException for more than 500 IDs
     *
     * @since 1.27.0
     */
    public function counts(array $itemIds): array;
}
