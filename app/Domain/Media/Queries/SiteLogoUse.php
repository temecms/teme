<?php

/**
 * Whether an image is the site's design.site_logo (issue 22), as
 * SiteIconUse does for the icon: the media library warns before it is
 * trashed, since a trashed logo leaves the header showing the site title.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use Teme\Contracts\Settings\SettingsReader;

final class SiteLogoUse
{
    /** The design setting that chooses the site logo. */
    public const string KEY = 'site_logo';

    /** The design settings group. */
    public const string GROUP = 'design';

    /** The picture types a logo may be: an SVG waits for its own cleaning step (issue 926). */
    public const array TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    /**
     * Whether this image is the live site logo.
     */
    public static function wanted(string $mediaId): bool
    {
        return self::chosen() === $mediaId;
    }

    /**
     * The live site logo's media ID, or null when none is chosen.
     */
    public static function chosen(): ?string
    {
        $id = app(SettingsReader::class)->string(self::GROUP, self::KEY);

        return $id === '' ? null : $id;
    }
}
