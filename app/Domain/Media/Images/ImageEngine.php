<?php

/**
 * Teme's own seam around the image library (study K decision 3A), so the
 * library or its driver can change without touching an Operation or a job.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Images;

interface ImageEngine
{
    /**
     * Whether the configured driver can read images of this media type.
     */
    public function canDecode(string $mimeType): bool;

    /**
     * Whether the configured driver can write images in this format
     * (webp, jpg, png or avif): AVIF depends on how the PHP extension was built.
     *
     * @since 1.20.1
     */
    public function canEncode(string $format): bool;

    /**
     * The image's size and whether it moves, or null when the driver can't
     * read it, such as a damaged file whose header still names an image.
     *
     * @return array{width: int, height: int, animated: bool}|null
     */
    public function inspect(string $path): ?array;

    /**
     * Writes a WebP variant at each width, never enlarged, and a square
     * thumbnail cropped around the focal point, into $directory. Decodes the
     * source once. Each file is written in $format (webp, jpg, png or avif),
     * except a site icon, which is always PNG.
     *
     * @param  list<int>  $widths
     * @param  array<string, array{0: int, 1: int}>  $share  the share images to make too, by key, each width × height (I-700)
     * @param  string  $format  the extension to write: webp, jpg, png or avif
     * @param  ImageEdits|null  $edits  how the source is turned, flipped and cropped first (issue 79); the focal point is in the picture that makes
     *
     * @return array<string, array{file: string, width: int, height: int, bytes: int}> keyed w<width>, thumb and each share key
     */
    public function variants(string $source, array $widths, int $thumbnail, int $focalX, int $focalY, string $directory, array $share = [], string $format = 'webp', ?ImageEdits $edits = null): array;

    /**
     * Writes one copy into $directory, decoding the source for it alone: a
     * width (`w640`, never enlarged), the square thumbnail around the focal
     * point, or a share image or site icon by its key and size. Made the first
     * time a page asks for it (issue 1012).
     *
     * @since 1.20.1
     *
     * @param  array{0: int, 1: int}|null  $size  width × height of a share image or icon; null for a width or the thumbnail
     * @param  string  $format  the extension to write: webp, jpg, png or avif
     * @param  ImageEdits|null  $edits  how the source is turned, flipped and cropped first, as for variants()
     *
     * @return array{file: string, width: int, height: int, bytes: int}
     */
    public function copy(string $source, string $key, ?array $size, int $thumbnail, int $focalX, int $focalY, string $directory, string $format = 'webp', ?ImageEdits $edits = null): array;

    /**
     * Decodes an image from its bytes and writes it again as a WebP still,
     * its longer side at most $longestSide pixels (never enlarged), at this
     * quality; null when the bytes aren't an image the driver can read.
     *
     * @return array{bytes: string, width: int, height: int}|null
     */
    public function reencode(string $bytes, int $longestSide, int $quality): ?array;

    /**
     * The picture's main colour as #rrggbb, read from its bytes; null when
     * they aren't an image the driver can read, or it is all transparent.
     *
     * @since 3.1.0
     */
    public function colour(string $bytes): ?string;
}
