<?php

/**
 * Images with a copy whose main colour hasn't been read yet (issue 1215), for
 * teme:media:colours. Uses the partial index media_colour_due.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use Illuminate\Support\Facades\DB;

final class ImagesNeedingColour
{
    /**
     * Up to $limit of them, by ID, each with its file version and copies.
     *
     * @return array<string, array{version: int, variants: array<string, array{path: string, width: int, height: int, bytes: int}>}>
     */
    public static function next(int $limit): array
    {
        return DB::table('media')
            ->whereNull('colour')
            ->where('kind', 'image')
            ->where('processing', 'ready')
            ->whereRaw("variants <> '{}'::jsonb")
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'file_version', 'variants'])
            ->mapWithKeys(fn (object $row): array => [(string) $row->id => ['version' => (int) $row->file_version, 'variants' => (array) json_decode((string) $row->variants, true)]])
            ->all();
    }
}
