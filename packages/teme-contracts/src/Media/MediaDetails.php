<?php

/**
 * The words kept with a file in the media library.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * The words kept with a file in the media library: at most 255 characters for
 * the title and the credit, 1,000 for the others.
 *
 * @since 1.34.0
 */
final readonly class MediaDetails
{
    /**
     * @param  string  $title  its title in the library
     * @param  string  $alt  what the picture shows, for people who can't see it
     * @param  string  $caption  its caption
     * @param  string  $credit  who made it
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $title,
        public string $alt = '',
        public string $caption = '',
        public string $credit = '',
    ) {}
}
