<?php

/**
 * One item in a media source's search results.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * One item in a media source's search results. Its thumbnail is fetched by
 * Teme, from a host the plugin's consent covers.
 *
 * @since 1.20.0
 */
final readonly class MediaSourceItem
{
    /**
     * @param  string  $id  the item's ID in the source, which pick() receives
     * @param  string  $thumbUrl  an https address of a small picture, on a host the plugin was agreed to reach
     * @param  string  $title  what the grid names it
     * @param  int  $width  the original's width in pixels
     * @param  int  $height  the original's height in pixels
     * @param  string  $credit  who made it, if the source says
     * @param  string  $licence  the licence it is under, if the source says
     *
     * @since 1.20.0
     */
    public function __construct(
        public string $id,
        public string $thumbUrl,
        public string $title,
        public int $width,
        public int $height,
        public string $credit = '',
        public string $licence = '',
    ) {}
}
