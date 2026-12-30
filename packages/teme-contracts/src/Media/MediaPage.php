<?php

/**
 * One page of MediaReader::list(): its files, and the cursor for the next
 * page.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * One page of MediaReader::list(): its files, and the cursor for the next
 * page.
 *
 * @since 1.42.0
 */
final readonly class MediaPage
{
    /**
     * @param  list<MediaItem>  $items
     * @param  string|null  $next  the cursor for the next page; null on the last page
     *
     * @since 1.42.0
     */
    public function __construct(
        public array $items,
        public ?string $next,
    ) {}
}
