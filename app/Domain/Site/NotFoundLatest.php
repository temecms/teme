<?php

/**
 * The latest published items a "not found" page offers as a way on: the
 * newest of the types Settings › Home page and lists ticks, in the page's language.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Addresses\ListingTypes;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Languages\PageLanguage;
use App\Domain\Site\ViewModels\ListingItem;

/**
 * Reads the newest items for `NotFoundView::$latest`.
 */
final class NotFoundLatest
{
    /** How many items a not-found page offers. */
    public const int COUNT = 6;

    public function __construct(private readonly ListingViews $listings, private readonly PageLanguage $page) {}

    /**
     * The newest published items, newest first, as cards; none when no type is ticked or none is published.
     *
     * @return list<ListingItem>
     */
    public function items(): array
    {
        $types = ListingTypes::onHome();

        if ($types === []) {
            return [];
        }

        app(RenderRecord::class)->tag(...array_map(PageTags::listOf(...), $types));

        $ids = ListingViews::inLanguage(ListingViews::archive($types), $this->page->stored())
            ->orderByDesc('contents.published_at')
            ->orderByDesc('contents.id')
            ->limit(self::COUNT)
            ->pluck('contents.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        return $this->listings->items($ids);
    }
}
