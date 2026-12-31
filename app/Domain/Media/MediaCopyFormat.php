<?php

/**
 * The file format the site's image copies are made in: Settings › Uploads and images's
 * "Copies in", WebP by default, or the original's own format, or AVIF where
 * the image driver can write it. It names the extension a copy's address ends
 * with, so a page can name every copy before it exists (issue 1012).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Media\Images\ImageEngine;
use Teme\Contracts\Settings\SettingsReader;

final class MediaCopyFormat
{
    public const string WEBP = 'webp';

    public const string ORIGINAL = 'original';

    public const string AVIF = 'avif';

    /** The extensions a copy may be made in, by the request's own extension. */
    public const array EXTENSIONS = ['webp', 'jpg', 'png', 'avif', SvgCleaner::EXTENSION];

    /**
     * The setting's value: webp, original or avif. An unknown value reads as webp.
     */
    public static function setting(): string
    {
        $value = app(SettingsReader::class)->string('media', 'copy_format');

        return in_array($value, [self::ORIGINAL, self::AVIF], true) ? $value : self::WEBP;
    }

    /**
     * The extension copies of an original with this extension are made in,
     * under the site's setting: jpg, png, webp or avif, never anything else.
     * "Same as the original" keeps JPEG, PNG and WebP; every other original
     * (GIF stills, BMP, HEIC) falls back to WebP. An SVG stays one under
     * every setting: its copy is the drawing itself, sharp at any size.
     */
    public static function extensionFor(string $originalExtension, ?string $setting = null): string
    {
        if (strtolower($originalExtension) === SvgCleaner::EXTENSION) {
            return SvgCleaner::EXTENSION;
        }

        $setting ??= self::setting();

        if ($setting === self::AVIF) {
            return app(ImageEngine::class)->canEncode(self::AVIF) ? 'avif' : 'webp';
        }

        if ($setting === self::ORIGINAL) {
            return match (strtolower($originalExtension)) {
                'jpg', 'jpeg' => 'jpg',
                'png' => 'png',
                'avif' => app(ImageEngine::class)->canEncode(self::AVIF) ? 'avif' : 'webp',
                default => 'webp',
            };
        }

        return 'webp';
    }

    /**
     * The media type a copy with this extension is served as.
     */
    public static function mimeOf(string $extension): string
    {
        return match ($extension) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'avif' => 'image/avif',
            SvgCleaner::EXTENSION => SvgCleaner::TYPE,
            default => 'image/webp',
        };
    }

    /**
     * The choices Settings › Uploads and images offers: AVIF only when the image driver can write it.
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [self::WEBP => 'WebP', self::ORIGINAL => 'Same as the original'];

        if (app(ImageEngine::class)->canEncode(self::AVIF)) {
            $choices[self::AVIF] = 'AVIF';
        }

        return $choices;
    }
}
