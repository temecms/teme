<?php

/**
 * An image a template draws with `<x-teme::image>`: the media item, the alt
 * text for this use (null for the item's own), whether it is decorative, and
 * its caption and credit, when known.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

/**
 * An image a template draws with `<x-teme::image>`: the media item, the alt
 * text for this use (null for the item's own), whether it is decorative, and
 * its caption and credit, when known.
 */
final readonly class ImageRef
{
    /**
     * @param  string  $id  the media item's ID, which `<x-teme::image>` takes
     * @param  string|null  $alt  the alt text for this use; null for the media item's own
     * @param  bool  $decorative  whether the image is decoration, drawn with empty alt text
     * @param  string|null  $caption  its caption, when known
     * @param  string|null  $credit  its credit, when known
     * @param  string|null  $colour  the picture's main colour as `#rrggbb`, a grey for a picture with hardly any colour; null when it isn't known
     * @param  int|null  $width  the picture's own width in pixels, before any copy is made; null when it isn't known
     * @param  int|null  $height  its own height in pixels, so a template can tell a tall picture from a wide one; null when it isn't known
     */
    public function __construct(
        public string $id,
        public ?string $alt,
        public bool $decorative,
        public ?string $caption = null,
        public ?string $credit = null,
        public ?string $colour = null,
        public ?int $width = null,
        public ?int $height = null,
    ) {}
}
