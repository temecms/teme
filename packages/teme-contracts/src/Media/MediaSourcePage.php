<?php

/**
 * One page of a media source's search.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * One page of a media source's search.
 *
 * @since next
 */
final readonly class MediaSourcePage
{
    /**
     * @param  list<MediaSourceItem>  $items  the items on this page
     * @param  bool  $more  whether a next page exists
     *
     * @since next
     */
    public function __construct(
        public array $items,
        public bool $more,
    ) {}
}
