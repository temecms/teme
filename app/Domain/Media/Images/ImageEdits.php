<?php

/**
 * How a picture was turned, flipped and cropped (issue 79): kept beside the
 * item and applied to its original each time a copy is made, so the original
 * never changes. First it is turned, by quarter turns to the right, then
 * flipped left to right, then cropped, the crop in parts of the width and
 * height it has by then.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Images;

final readonly class ImageEdits
{
    /** The smallest part of a side a crop keeps. */
    public const float LEAST = 0.01;

    /**
     * @param  int  $turn  quarter turns to the right, 0 to 3
     * @param  array{x: float, y: float, w: float, h: float}|null  $crop  the part that is kept, or null for all of it
     * @param  int  $width  the original's, upright
     * @param  int  $height  the original's, upright
     */
    public function __construct(
        public int $turn,
        public bool $flip,
        public ?array $crop,
        public int $width,
        public int $height,
    ) {}

    /**
     * The edits as media.edits holds them, or null for a picture shown as it was uploaded.
     */
    public static function stored(mixed $value): ?self
    {
        $edits = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($edits)) {
            return null;
        }

        $crop = $edits['crop'] ?? null;

        return new self(
            (int) $edits['turn'],
            (bool) $edits['flip'],
            // PostgreSQL keeps 1.0 as 1, and the keys in an order of its own.
            is_array($crop) ? ['x' => (float) $crop['x'], 'y' => (float) $crop['y'], 'w' => (float) $crop['w'], 'h' => (float) $crop['h']] : null,
            (int) $edits['of'][0],
            (int) $edits['of'][1],
        );
    }

    /**
     * @return array{turn: int, flip: bool, crop: array{x: float, y: float, w: float, h: float}|null, of: array{0: int, 1: int}}
     */
    public function toArray(): array
    {
        return ['turn' => $this->turn, 'flip' => $this->flip, 'crop' => $this->crop, 'of' => [$this->width, $this->height]];
    }

    /**
     * Whether the picture is as it was uploaded.
     */
    public function isNone(): bool
    {
        return $this->turn === 0 && ! $this->flip && $this->crop === null;
    }

    /**
     * The size once turned, before the crop.
     *
     * @return array{0: int, 1: int}
     */
    public function turnedSize(): array
    {
        return $this->turn % 2 === 1 ? [$this->height, $this->width] : [$this->width, $this->height];
    }

    /**
     * The part that is kept, in pixels of the turned picture: its left, top, width and height.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public function box(): array
    {
        [$width, $height] = $this->turnedSize();

        if ($this->crop === null) {
            return [0, 0, $width, $height];
        }

        $left = min($width - 1, (int) round($this->crop['x'] * $width));
        $top = min($height - 1, (int) round($this->crop['y'] * $height));

        return [$left, $top, max(1, min($width - $left, (int) round($this->crop['w'] * $width))), max(1, min($height - $top, (int) round($this->crop['h'] * $height)))];
    }
}
