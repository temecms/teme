<?php

/**
 * The library files that came from a plugin’s media source, by the source’s
 * own item IDs (issue 1291), so one is never brought in twice.
 *
 * @package Teme
 * @since   2.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Media\Models\Media;
use App\Domain\Media\Sources\MediaSourceOffer;
use Illuminate\Support\Facades\DB;

final readonly class MediaSourceItems
{
    /**
     * Returns the library file each of these items is, by item ID; an item
     * never brought in, or whose file is in the trash, is left out.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, string>
     */
    public function of(MediaSourceOffer $offer, array $itemIds): array
    {
        return $itemIds === [] ? [] : DB::table('media_source_items as i')
            ->join('media as m', 'm.id', '=', 'i.media_id')->whereNull('m.deleted_at')
            ->where('i.plugin', $offer->plugin->code)->where('i.source', $offer->id)->whereIn('i.item_id', $itemIds)
            ->pluck('i.media_id', 'i.item_id')->map(strval(...))->all();
    }

    /**
     * Returns the library file this item is, or null when there is none.
     */
    public function one(MediaSourceOffer $offer, string $itemId): ?Media
    {
        $id = $this->of($offer, [$itemId])[$itemId] ?? null;

        return $id === null ? null : Media::query()->find($id);
    }
}
