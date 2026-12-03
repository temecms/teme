<?php

/**
 * Where a plugin's own values on items are kept (issue 856): one object
 * under its key in the fields of items, their revisions and their unsaved
 * work. Counts the items that hold them; the removal is RemovePluginData's.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Seo;

use Illuminate\Support\Facades\DB;

final class PluginItemValues
{
    /** The tables whose `fields` may hold a plugin's values. */
    public const array TABLES = ['contents', 'content_revisions', 'content_autosaves'];

    /**
     * Returns how many items hold the plugin's values in any version, the
     * trash included.
     */
    public static function itemCount(string $code): int
    {
        return (int) DB::table('content_revisions')
            ->whereRaw('jsonb_exists(fields, ?)', [SeoDeclarations::fieldsKey($code)])
            ->distinct()
            ->count('content_id');
    }

    /**
     * Returns the IDs of the items that hold the plugin's values in any
     * version or unsaved work, the trash included.
     *
     * @return list<string>
     */
    public static function itemIds(string $code): array
    {
        $key = SeoDeclarations::fieldsKey($code);

        return DB::table('contents')->whereRaw('jsonb_exists(fields, ?)', [$key])->pluck('id')
            ->merge(DB::table('content_revisions')->whereRaw('jsonb_exists(fields, ?)', [$key])->distinct()->pluck('content_id'))
            ->merge(DB::table('content_autosaves')->whereRaw('jsonb_exists(fields, ?)', [$key])->pluck('content_id'))
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values()
            ->all();
    }
}
