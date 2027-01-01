<?php

/**
 * The site logo as a theme draws it (issue 22): design.site_logo while it is
 * a live image, with the site's name as its alt text; null when none is
 * chosen or it is in the trash, and the header shows the title instead.
 * Read once, the first time a template asks; the page records the image's
 * tag, so trashing or restoring it refreshes the page.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Media\Queries\SiteLogoUse;
use App\Domain\Site\ViewModels\ImageRef;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final class SiteLogo
{
    private bool $read = false;

    private ?ImageRef $image = null;

    public function __construct(private readonly SettingsReader $settings, private readonly string $name) {}

    /**
     * The logo, its alt text the site's name; null for none, and for one in the trash.
     */
    public function image(): ?ImageRef
    {
        if ($this->read) {
            return $this->image;
        }

        $this->read = true;
        $id = $this->settings->string(SiteLogoUse::GROUP, SiteLogoUse::KEY);

        if ($id === '') {
            return null;
        }

        app(RenderRecord::class)->tag(PageTags::media($id));

        $live = DB::table('media')->where('id', $id)->where('kind', 'image')->whereNull('deleted_at')->first(['colour', 'width', 'height']);
        $this->image = $live === null ? null : new ImageRef($id, $this->name, false, colour: (string) $live->colour === '' ? null : (string) $live->colour, width: (int) $live->width ?: null, height: (int) $live->height ?: null);

        return $this->image;
    }
}
