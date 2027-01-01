<?php

/**
 * The registered set of image variants every image gets (study K, §7). A
 * change to the widths, the thumbnail or the quality raises SET, and
 * teme:media:regenerate remakes every older item. Images used as a featured
 * or social image also get the share images (I-855), which change no SET.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

final class MediaVariants
{
    public const int SET = 1;

    /** @var list<int> */
    public const array WIDTHS = [320, 640, 960, 1280, 1920, 2560];

    public const int THUMBNAIL = 300;

    public const int QUALITY = 80;

    /** The width ImageMarkup aims its plain `src` at. */
    public const int SRC_WIDTH = 1000;

    /**
     * The share images an image gets once it is used as a featured or social
     * image (I-700, I-855): the social card, then three crops for search
     * engines, each width × height. No key starts with "w", which
     * MediaUrls::largest() would read as a width.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const array SHARE = ['social' => [1200, 630], 'crop-16x9' => [1200, 675], 'crop-4x3' => [1200, 900], 'crop-1x1' => [1200, 1200]];

    /**
     * The site-icon sizes an image gets once it is chosen as design.site_icon
     * (issue 388): square favicon and home-screen sizes. Queued like share
     * images; never made during a page view.
     *
     * @var array<string, array{0: int, 1: int}>
     *
     * @since 1.8.0
     */
    public const array ICONS = ['icon-32' => [32, 32], 'icon-180' => [180, 180], 'icon-192' => [192, 192], 'icon-512' => [512, 512]];

    /**
     * The sizes an upload warms up after commit: the thumbnail, and the width
     * ImageMarkup uses as `src` (issue 1012). Every other size is made the
     * first time it is asked for.
     *
     * @since 1.20.1
     *
     * @return list<string>
     */
    public static function warmKeys(int $originalWidth): array
    {
        $widths = self::widthsFor($originalWidth);
        $best = $widths[0];

        foreach ($widths as $width) {
            if (abs($width - self::SRC_WIDTH) <= abs($best - self::SRC_WIDTH)) {
                $best = $width;
            }
        }

        return ["w{$best}", 'thumb'];
    }

    /**
     * Every size a page can name for an original this wide, before any copy
     * exists: its widths, then the thumbnail. Share images and site icons
     * are not here: they are made on the queue when an image is chosen for them.
     *
     * @since 1.20.1
     *
     * @return list<string>
     */
    public static function onDemandKeys(int $originalWidth): array
    {
        return [...array_map(fn (int $width): string => "w{$width}", self::widthsFor($originalWidth)), 'thumb'];
    }

    /**
     * Every size a page can name for an original of this type: an SVG is
     * drawn at any size from one file, so it has its own width and the
     * thumbnail's name, and nothing between.
     *
     * @since 5.0.0
     *
     * @return list<string>
     */
    public static function keysOf(string $extension, int $originalWidth): array
    {
        return $extension === SvgCleaner::EXTENSION ? ['w'.min($originalWidth, max(self::WIDTHS)), 'thumb'] : self::onDemandKeys($originalWidth);
    }

    /**
     * The file extension a copy is stored with. Site icons are PNG, because iOS reads an
     * apple-touch-icon and some browsers read a favicon only as PNG; every other size takes
     * the site's copy format ($format: webp, jpg, png or avif, as MediaCopyFormat resolves it).
     */
    public static function extensionOf(string $key, string $format = 'webp'): string
    {
        return array_key_exists($key, self::ICONS) ? 'png' : $format;
    }

    /**
     * A share image's size for an original this big: its ratio at the
     * largest the original allows, never enlarged.
     *
     * @return array{0: int, 1: int}
     */
    public static function shareSize(int $width, int $height, int $shareWidth, int $shareHeight): array
    {
        $scale = min(1, $width / $shareWidth, $height / $shareHeight);

        return [(int) round($shareWidth * $scale), (int) round($shareHeight * $scale)];
    }

    /**
     * The widths to make for an original this wide: every registered width
     * narrower than it, plus its own width when that is under the largest.
     * Never enlarged.
     *
     * @return list<int>
     */
    public static function widthsFor(int $originalWidth): array
    {
        $largest = self::WIDTHS[array_key_last(self::WIDTHS)];
        $widths = array_values(array_filter(self::WIDTHS, fn (int $width): bool => $width < $originalWidth));
        $top = min($originalWidth, $largest);

        if (! in_array($top, $widths, true)) {
            $widths[] = $top;
        }

        return $widths;
    }
}
