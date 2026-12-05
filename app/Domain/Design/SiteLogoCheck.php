<?php

/**
 * The site logo's own check (issue 22): a PNG, JPEG or WebP picture, since
 * an SVG needs a cleaning step of its own first (issue 926). Anything that
 * isn't a live image is left to the media type's own rule.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design;

use App\Domain\Media\Queries\SiteLogoUse;
use App\Domain\Settings\SettingsCheck;
use Illuminate\Support\Facades\DB;

final class SiteLogoCheck implements SettingsCheck
{
    public function group(): string
    {
        return SiteLogoUse::GROUP;
    }

    public function problems(array $values): array
    {
        $id = $values[SiteLogoUse::KEY] ?? null;

        if (! is_string($id) || trim($id) === '') {
            return [];
        }

        $type = DB::table('media')->where('id', trim($id))->where('kind', 'image')->whereNull('deleted_at')->value('mime_type');

        if ($type === null || in_array(strtolower((string) $type), SiteLogoUse::TYPES, true)) {
            return [];
        }

        return ['values.'.SiteLogoUse::KEY => __('The logo must be a PNG, JPEG or WebP picture.')];
    }
}
