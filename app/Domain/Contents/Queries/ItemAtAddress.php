<?php

/**
 * The post, page or other item an address typed or pasted belongs to
 * (issue 1862): its address now, one it had before, or one a redirect leads
 * to it from. The address may carry the site's own name or not, and the
 * first and last `/` or not.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\PublicRequestPath;
use App\Domain\Contents\Models\Content;
use App\Domain\Redirects\RedirectSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ItemAtAddress
{
    /**
     * Returns the item's ID, or null for words, another site's address, an
     * address nothing here has, or an item not published yet that this
     * person may not edit.
     */
    public static function find(string $typed, ?User $person): ?string
    {
        $path = self::path($typed);
        $id = $path === null ? null : self::at($path);
        $content = $id === null ? null : Content::query()->find($id);

        if ($content === null) {
            return null;
        }

        return $content->status === 'published' || $person?->can('update', $content) === true ? (string) $content->id : null;
    }

    /**
     * The path on this site, as the path table keeps one, of an address:
     * null for words and for another site's.
     */
    private static function path(string $typed): ?string
    {
        $typed = trim($typed);

        if ($typed === '' || preg_match('/\s/u', $typed) === 1 || ! RedirectSource::readable($typed)) {
            return null;
        }

        $path = preg_split('/[?#]/', $typed, 2)[0] ?? '';
        $scheme = preg_match('~^(?:https?:)?//([^/]+)(.*)$~i', $path, $whole) === 1;

        if ($scheme || preg_match('~^([^/]+)(/.*)?$~', $path, $whole) === 1) {
            $ours = self::bare($whole[1]) === self::bare((string) preg_replace('~^https?://([^/]+).*$~i', '$1', url('/')));

            if (! $ours && $scheme) {
                return null;
            }

            $path = $ours ? ($whole[2] ?? '') : $path;
        }

        $path = PublicRequestPath::normalise($path);

        return mb_strlen($path) <= RedirectSource::LONGEST ? $path : null;
    }

    /**
     * A host as two of them are compared: lower case, without `www.`.
     */
    private static function bare(string $host): string
    {
        return (string) preg_replace('/^www\./', '', mb_strtolower($host));
    }

    private static function at(string $path): ?string
    {
        if ($path === '') {
            $settings = AddressSettings::current();

            return $settings->frontShows === AddressSettings::FRONT_PAGE ? $settings->frontPageId : null;
        }

        // Now or before: a row of its history leads to the same item.
        $here = DB::table('paths')->where('path', $path)->first(['target_type', 'target_id']);

        if ($here !== null) {
            return $here->target_type === 'content' ? (string) $here->target_id : null;
        }

        $sent = DB::table('redirects')->where('source', $path)->where('kind', 'exact')->where('enabled', true)->where('target_kind', 'content')->value('target');

        return $sent === null ? null : (string) $sent;
    }
}
