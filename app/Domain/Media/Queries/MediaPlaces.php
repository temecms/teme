<?php

/**
 * How many items use each of a page's files. An item counts once however
 * often it uses a file, and once for its saved and published versions
 * together, which media's own two counters keep apart (issue 76).
 *
 * @package Teme
 * @since   3.3.4
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use Illuminate\Support\Facades\DB;

final class MediaPlaces
{
    /**
     * The number of items using each file, for those that any item uses.
     *
     * @param  list<string>  $mediaIds  one page's files
     *
     * @return array<string, int>
     */
    public static function counts(array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }

        return DB::table('media_usages')
            ->whereIn('media_id', $mediaIds)
            ->groupBy('media_id')
            ->selectRaw('media_id, count(DISTINCT content_id) AS places')
            ->pluck('places', 'media_id')
            ->map(fn (mixed $places): int => (int) $places)
            ->all();
    }
}
