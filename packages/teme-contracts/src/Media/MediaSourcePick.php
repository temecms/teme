<?php

/**
 * The file a media source gives for one chosen item, with the details kept with it.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * The file a media source gives for one chosen item, with the details Teme
 * keeps with it in the library.
 *
 * @since 1.20.0
 */
final readonly class MediaSourcePick
{
    /**
     * @param  string  $url  an https address of the file, on a host the plugin was agreed to reach
     * @param  string  $title  the library title
     * @param  string  $alt  the alt text, empty for none
     * @param  string  $caption  the caption, up to 2,000 characters
     * @param  string  $credit  the credit, up to 255 characters
     * @param  string  $licence  the licence, up to 255 characters
     * @param  string|null  $fileName  the name to store the file under, or null for the address's
     *
     * @since 1.20.0
     */
    public function __construct(
        public string $url,
        public string $title,
        public string $alt = '',
        public string $caption = '',
        public string $credit = '',
        public string $licence = '',
        public ?string $fileName = null,
    ) {}
}
