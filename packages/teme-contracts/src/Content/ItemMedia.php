<?php

/**
 * One picture or file used in a published public item, with its public
 * address.
 *
 * @package Teme
 * @since   1.40.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * One picture or file used in a published public item, with its public
 * address. Addresses are made when read, from the current site address.
 *
 * @since 1.40.0
 */
final readonly class ItemMedia
{
    /**
     * @param  string  $id  the media item's ID
     * @param  string  $kind  `image`, `audio`, `video` or `document`
     * @param  string  $mimeType  the uploaded file's type; a picture's sizes may be served as another
     * @param  string  $address  the file's public address, absolute; a picture's widest size
     * @param  list<ImageSize>  $sizes  every size of a picture, narrowest first; empty for any other file
     * @param  string|null  $alt  the library's alt text; null when none. A picture's own block may carry another
     * @param  string  $title  the library's title
     *
     * @since 1.40.0
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $mimeType,
        public string $address,
        public array $sizes = [],
        public ?string $alt = null,
        public string $title = '',
    ) {}
}
