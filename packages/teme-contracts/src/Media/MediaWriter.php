<?php

/**
 * How a plugin granted media.write adds media, including from an outside
 * address on a host the administrator agreed to.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use Teme\Contracts\Content\WriteRefused;

/**
 * How a plugin granted media.write adds media, including from an outside
 * address on a host the administrator agreed to.
 *
 * @since 1.0.0
 */
interface MediaWriter
{
    /**
     * Stores a file fetched from an agreed host. With a file name, the file
     * is stored under that name, cleaned of path parts and unsafe characters
     * and kept to its extension; without one, the name comes from the address.
     *
     * @throws WriteRefused
     *
     * @since 1.0.0
     * @since 1.11.0 Takes $fileName.
     * @since 1.20.0 Takes $caption (up to 2,000 characters), $credit and $licence (up to 255 each), written to the item.
     */
    public function fromAddress(string $url, string $actingPersonId, ?string $alt = null, ?string $title = null, ?string $fileName = null, ?string $caption = null, ?string $credit = null, ?string $licence = null): MediaRef;
}
