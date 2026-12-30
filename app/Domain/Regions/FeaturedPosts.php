<?php

/**
 * The posts a featured posts card lists, read when the page is drawn: the
 * chosen ones in their order, or those of a type in the page's language in
 * the card's order, or a mix of them that changes each day, optionally filed
 * under one term and without what the page shows already. The page records
 * what it shows
 * by the page cache's own tags, so the purges that exist already redraw it
 * (I-263).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Regions;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Cards\Types\FeaturedPostsCard;
use App\Domain\Site\ListingViews;
use App\Domain\Site\SiteDates;
use App\Domain\Site\TypeItems;
use App\Domain\Site\ViewModels\ListingItem;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;

final readonly class FeaturedPosts
{
    public function __construct(
        private ListingViews $views,
        private RenderRecord $record,
        private ContentTypeRegistry $types,
        private TypeItems $picks,
    ) {}

    /**
     * The list a card with these attributes shows: published, live items
     * that aren't private, as ListingItem, at most twelve; [] for a type
     * that isn't public or a term that no longer exists.
     *
     * @param  array<string, mixed>  $attrs
     *
     * @return list<ListingItem>
     */
    public function items(array $attrs): array
    {
        if (($attrs['source'] ?? 'latest') === 'chosen') {
            $ids = array_slice(array_values(array_filter((array) ($attrs['items'] ?? []), 'is_string')), 0, FeaturedPostsCard::MOST);

            if ($ids === []) {
                return [];
            }

            // Each chosen item is recorded, shown or not, so a change to any of them purges the page.
            $this->record->tag(...array_map(PageTags::content(...), $ids));

            $public = array_values(array_map(
                fn (ContentType $type): string => $type->key,
                array_filter($this->types->all(), fn (ContentType $type): bool => $type->public),
            ));
            $live = ListingViews::archive($public)->whereIn('contents.id', $ids)->pluck('contents.id')->map(fn (mixed $id): string => (string) $id)->all();

            // Only published, live, public items, in the order they were chosen.
            return $this->views->items(array_values(array_filter($ids, fn (string $id): bool => in_array($id, $live, true))));
        }

        $type = (string) ($attrs['type'] ?? 'post');
        $termId = $attrs['termId'] ?? null;
        $random = ($attrs['source'] ?? 'latest') === 'random';
        $query = $this->picks->query($type, is_string($termId) && $termId !== '' ? $termId : null, ($attrs['unique'] ?? false) === true);

        // A mix changes with the day, not with each new item: a page showing one isn't redrawn at every publish.
        if (! $random && $this->types->has($type) && $this->types->get($type)->public) {
            $this->record->tag(PageTags::listOf($type));
        }

        if ($query === null) {
            return [];
        }

        $count = max(1, min(FeaturedPostsCard::MOST, (int) ($attrs['count'] ?? 5)));
        $ids = TypeItems::ids($random
            ? $query->orderByRaw('hashtextextended(contents.id::text, ?)', [self::seed($attrs, $type)])->orderByDesc('contents.id')
            : TypeItems::order($query, is_string($attrs['order'] ?? null) ? $attrs['order'] : TypeItems::NEWEST), $count);

        // A mix with room left takes the next item published.
        if ($random && count($ids) < $count) {
            $this->record->tag(PageTags::listOf($type));
        }

        return $this->views->items($ids);
    }

    /**
     * The number a mix is ordered by: the same all day in the site's time
     * zone, so every page and every redraw shows the same items, and another
     * for each card and each day (issue 1897).
     *
     * @param  array<string, mixed>  $attrs
     */
    private static function seed(array $attrs, string $type): int
    {
        return crc32(implode('|', [
            SiteDates::inSite(now())->toDateString(),
            is_string($attrs['id'] ?? null) ? $attrs['id'] : '',
            $type,
            is_string($attrs['termId'] ?? null) ? $attrs['termId'] : '',
        ]));
    }
}
