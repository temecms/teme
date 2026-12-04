<?php

/**
 * A feed item's featured image as a format writes it: an absolute address, its media type when known, its size, and its file's length in bytes.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Feeds;

final readonly class FeedImage
{
    public function __construct(
        public string $url,
        public ?string $type,
        public int $width,
        public int $height,
        public int $length = 0,
    ) {}

    /**
     * The picture as the top of an item's body: its address, the alt text, and its size.
     */
    public function html(string $alt): string
    {
        return sprintf('<img src="%s" alt="%s" width="%d" height="%d">', e($this->url), e($alt), $this->width, $this->height);
    }
}
