<?php

/**
 * Reads content_links for plugins: which published public items link to
 * which, a page at a time, and how many each way (issue 1189).
 *
 * @package Teme
 * @since   2.4.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Api\Live;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Teme\Contracts\Content\ItemLinkCounts;
use Teme\Contracts\Content\ItemLinksReader;

/**
 * Reads the published rows of content_links for plugins. Both ends must be
 * items any visitor can open, so a plugin never learns that a draft, a
 * private or a protected item exists; an item's link to itself isn't counted.
 */
final readonly class ItemLinks implements ItemLinksReader
{
    /** The most IDs one call answers or takes. */
    public const int MOST = 500;

    /**
     * Returns the IDs of the open items this one links to, after a cursor.
     *
     * @return list<string>
     */
    public function linksFrom(string $itemId, ?string $after = null, int $limit = 100): array
    {
        return self::page('from_content_id', 'to_content_id', $itemId, $after, $limit);
    }

    /**
     * Returns the IDs of the open items that link to this one, after a cursor.
     *
     * @return list<string>
     */
    public function linksTo(string $itemId, ?string $after = null, int $limit = 100): array
    {
        return self::page('to_content_id', 'from_content_id', $itemId, $after, $limit);
    }

    /**
     * Returns how many open items each links to and is linked from, by ID.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, ItemLinkCounts>
     */
    public function counts(array $itemIds): array
    {
        if (count($itemIds) > self::MOST) {
            throw new InvalidArgumentException('Count the links of at most 500 items at a time.');
        }

        $open = self::open(DB::table('contents'))->whereIn('contents.id', $itemIds)->pluck('contents.id')->all();
        $out = self::tally('from_content_id', 'to_content_id', $open);
        $in = self::tally('to_content_id', 'from_content_id', $open);
        $counts = [];

        foreach ($open as $id) {
            $counts[(string) $id] = new ItemLinkCounts($out[$id] ?? 0, $in[$id] ?? 0);
        }

        return $counts;
    }

    /**
     * The other ends of one item's links, after a cursor.
     *
     * @return list<string>
     */
    private static function page(string $end, string $other, string $itemId, ?string $after, int $limit): array
    {
        if ($limit < 1 || $limit > self::MOST) {
            throw new InvalidArgumentException('Read 1 to 500 links at a time.');
        }

        if (! self::open(DB::table('contents'))->where('contents.id', $itemId)->exists()) {
            return [];
        }

        return array_values(array_map(strval(...), self::links($other)
            ->where("content_links.{$end}", $itemId)
            ->when($after !== null, fn (Builder $query) => $query->where("content_links.{$other}", '>', $after))
            ->orderBy("content_links.{$other}")
            ->limit($limit)
            ->pluck("content_links.{$other}")
            ->all()));
    }

    /**
     * How many open items stand at the other end of each item's links.
     *
     * @param  array<array-key, mixed>  $ids
     *
     * @return array<string, int>
     */
    private static function tally(string $end, string $other, array $ids): array
    {
        return self::links($other)
            ->whereIn("content_links.{$end}", $ids)
            ->groupBy("content_links.{$end}")
            ->selectRaw("content_links.{$end} as id, count(*) as links")
            ->pluck('links', 'id')
            ->map(fn (mixed $links): int => (int) $links)
            ->all();
    }

    /**
     * The published links whose $other end is an open item, not a link to itself.
     */
    private static function links(string $other): Builder
    {
        return self::open(DB::table('content_links')->join('contents', 'contents.id', '=', "content_links.{$other}"))
            ->where('content_links.scope', 'published')
            ->whereColumn('content_links.from_content_id', '<>', 'content_links.to_content_id');
    }

    /**
     * Keeps to items any visitor can open.
     */
    private static function open(Builder $contents): Builder
    {
        return Live::publicOnly(Live::apply($contents));
    }
}
