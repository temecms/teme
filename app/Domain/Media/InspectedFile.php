<?php

/**
 * What inspecting an uploaded file found: its detected type, kind and
 * extension, its size and fingerprint, and an image's dimensions.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

final readonly class InspectedFile
{
    public function __construct(
        public string $mimeType,
        public string $kind,
        public string $extension,
        public int $sizeBytes,
        public string $sha256,
        public ?int $width,
        public ?int $height,
        public bool $animated,
        /** What is stored in the file's place, such as an SVG once cleaned; null for the file as it is. */
        public ?string $contents = null,
    ) {}

    /**
     * What is stored, opened to be read: the file at $path, or what takes its place.
     *
     * @return resource|false
     */
    public function open(string $path): mixed
    {
        if ($this->contents === null) {
            return fopen($path, 'rb');
        }

        $stream = fopen('php://temp', 'r+b');

        if ($stream !== false) {
            fwrite($stream, $this->contents);
            rewind($stream);
        }

        return $stream;
    }
}
