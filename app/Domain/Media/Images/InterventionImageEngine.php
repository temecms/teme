<?php

/**
 * The ImageEngine on Intervention Image 4, with the GD or Imagick driver. It
 * applies the camera's orientation, strips metadata, and turns animations
 * into stills from their first frame: only that frame is ever decoded, since
 * decoding every frame of a long animation runs out of memory (issue 806).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Images;

use App\Domain\Media\MediaVariants;
use Imagick;
use Intervention\Image\Direction;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Exceptions\FilesystemException;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ExceptionInterface;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

final class InterventionImageEngine implements ImageEngine
{
    private readonly ImageManager $manager;

    public function __construct(private readonly string $driver)
    {
        $this->manager = new ImageManager(
            $driver === 'imagick' ? ImagickDriver::class : GdDriver::class,
            autoOrientation: true,
            decodeAnimation: false,
            strip: true,
        );
    }

    public function canDecode(string $mimeType): bool
    {
        if (! str_starts_with($mimeType, 'image/')) {
            return false;
        }

        // supports() checks both the driver and how the PHP extension was
        // built, so a GD built without AVIF answers false for AVIF.
        try {
            return $this->manager->driver->supports($mimeType);
        } catch (Throwable) {
            return false;
        }
    }

    public function canEncode(string $format): bool
    {
        return match ($format) {
            'webp', 'jpg', 'png' => true,
            'avif' => $this->driver === 'imagick'
                ? class_exists(Imagick::class) && Imagick::queryFormats('AVIF') !== []
                : function_exists('imageavif'),
            default => false,
        };
    }

    public function inspect(string $path): ?array
    {
        // A frame GD can't read warns rather than throws (intervention/gif's
        // Splitter calls imagecreatefromstring() without @), and Laravel makes
        // the warning an ErrorException.
        try {
            $image = $this->manager->decodePath($path);
        } catch (Throwable) {
            return null;
        }

        // Only the first frame is decoded, so a GIF damaged after it is caught by reading its blocks.
        if (! Animation::intact($path)) {
            return null;
        }

        return ['width' => $image->width(), 'height' => $image->height(), 'animated' => Animation::in($path)];
    }

    public function variants(string $source, array $widths, int $thumbnail, int $focalX, int $focalY, string $directory, array $share = [], string $format = 'webp', ?ImageEdits $edits = null): array
    {
        $image = $this->edited($this->decode($source), $edits);

        $made = [];

        foreach ($widths as $width) {
            $made["w{$width}"] = $this->write((clone $image)->scaleDown(width: $width), $directory, "w{$width}", $format);
        }

        [$resizedWidth, $resizedHeight, $x, $y] = FocalCrop::square($image->width(), $image->height(), $thumbnail, $focalX, $focalY);
        $made['thumb'] = $this->write((clone $image)->resize($resizedWidth, $resizedHeight)->crop($thumbnail, $thumbnail, x: $x, y: $y), $directory, 'thumb', $format);

        foreach ($share as $key => [$shareWidth, $shareHeight]) {
            [$cropWidth, $cropHeight] = MediaVariants::shareSize($image->width(), $image->height(), $shareWidth, $shareHeight);
            [$resizedWidth, $resizedHeight, $x, $y] = FocalCrop::fit($image->width(), $image->height(), $cropWidth, $cropHeight, $focalX, $focalY);
            $made[$key] = $this->write((clone $image)->resize($resizedWidth, $resizedHeight)->crop($cropWidth, $cropHeight, x: $x, y: $y), $directory, $key, $format);
        }

        return $made;
    }

    public function copy(string $source, string $key, ?array $size, int $thumbnail, int $focalX, int $focalY, string $directory, string $format = 'webp', ?ImageEdits $edits = null): array
    {
        $image = $this->edited($this->decode($source), $edits);

        if ($size !== null) {
            [$cropWidth, $cropHeight] = MediaVariants::shareSize($image->width(), $image->height(), $size[0], $size[1]);
            [$resizedWidth, $resizedHeight, $x, $y] = FocalCrop::fit($image->width(), $image->height(), $cropWidth, $cropHeight, $focalX, $focalY);

            return $this->write($image->resize($resizedWidth, $resizedHeight)->crop($cropWidth, $cropHeight, x: $x, y: $y), $directory, $key, $format);
        }

        if ($key === 'thumb') {
            [$resizedWidth, $resizedHeight, $x, $y] = FocalCrop::square($image->width(), $image->height(), $thumbnail, $focalX, $focalY);

            return $this->write($image->resize($resizedWidth, $resizedHeight)->crop($thumbnail, $thumbnail, x: $x, y: $y), $directory, 'thumb', $format);
        }

        return $this->write($image->scaleDown(width: (int) substr($key, 1)), $directory, $key, $format);
    }

    public function reencode(string $bytes, int $longestSide, int $quality): ?array
    {
        try {
            $image = $this->manager->decodeBinary($bytes);

            if ($image->isAnimated()) {
                $image->removeAnimation();
            }

            $longest = max($image->width(), $image->height());

            if ($longest > $longestSide) {
                // Both sides held to the limit, so the shape holds and the longer side lands on it.
                $image->scaleDown(width: $longestSide, height: $longestSide);
            }

            $encoded = (string) $image->encodeUsingFormat(Format::WEBP, quality: $quality);
        } catch (ExceptionInterface) {
            return null;
        }

        return ['bytes' => $encoded, 'width' => $image->width(), 'height' => $image->height()];
    }

    public function colour(string $bytes): ?string
    {
        $pixels = [];

        try {
            $image = $this->manager->decodeBinary($bytes)->scaleDown(width: 40, height: 40);

            for ($y = 0; $y < $image->height(); $y++) {
                for ($x = 0; $x < $image->width(); $x++) {
                    $colour = $image->colorAt($x, $y);

                    if ($colour->alpha()->normalized() < 0.5) {
                        continue;
                    }

                    [$red, $green, $blue] = sscanf(substr($colour->toHex(), 0, 6), '%2x%2x%2x');
                    $pixels[] = [(int) $red, (int) $green, (int) $blue];
                }
            }
        } catch (Throwable) {
            return null;
        }

        return MainColour::of($pixels);
    }

    /**
     * The source decoded as a still: an animation keeps only its first frame.
     *
     * @throws UnreadableImage when the picture itself can't be decoded
     */
    private function decode(string $source): ImageInterface
    {
        try {
            $image = $this->manager->decodePath($source);
        } catch (Throwable $undecoded) {
            // A file that couldn't be read says nothing about the picture.
            if ($undecoded instanceof FilesystemException) {
                throw $undecoded;
            }

            throw new UnreadableImage($undecoded->getMessage(), previous: $undecoded);
        }

        if ($image->isAnimated()) {
            $image->removeAnimation();
        }

        return $image;
    }

    /**
     * The picture turned, flipped and cropped, in that order (ImageEdits).
     */
    private function edited(ImageInterface $image, ?ImageEdits $edits): ImageInterface
    {
        if ($edits === null) {
            return $image;
        }

        if ($edits->turn > 0) {
            $image->rotate(90 * $edits->turn);
        }

        if ($edits->flip) {
            $image->flip(Direction::HORIZONTAL);
        }

        if ($edits->crop !== null) {
            [$left, $top, $width, $height] = $edits->box();
            $image->crop($width, $height, x: $left, y: $top);
        }

        return $image;
    }

    /**
     * @return array{file: string, width: int, height: int, bytes: int}
     */
    private function write(ImageInterface $image, string $directory, string $key, string $format = 'webp'): array
    {
        $extension = MediaVariants::extensionOf($key, $format);
        $file = $directory.DIRECTORY_SEPARATOR.$key.'.'.$extension;
        $bytes = (string) match ($extension) {
            'png' => $image->encodeUsingFormat(Format::PNG),
            'jpg' => $image->encodeUsingFormat(Format::JPEG, quality: MediaVariants::QUALITY),
            'avif' => $image->encodeUsingFormat(Format::AVIF, quality: MediaVariants::QUALITY),
            default => $image->encodeUsingFormat(Format::WEBP, quality: MediaVariants::QUALITY),
        };
        file_put_contents($file, $bytes);

        return ['file' => $file, 'width' => $image->width(), 'height' => $image->height(), 'bytes' => strlen($bytes)];
    }
}
