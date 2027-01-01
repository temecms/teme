<?php

/**
 * A public type's published items as a list on a page picks them, for the
 * Featured posts card and `<x-teme::items>` alike: in the page's language,
 * optionally filed under one term, without what the page shows already, in
 * one of the orders both offer. It records what the list depends on, so the
 * page is drawn again when that changes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Languages\PageLanguage;
use App\Domain\Taxonomy\Queries\TermTree;
use App\Domain\Types\ContentTypeRegistry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class TypeItems
{
    public const string NEWEST = 'newest';

    public const string OLDEST = 'oldest';

    public const string A_TO_Z = 'a-z';

    public const string Z_TO_A = 'z-a';

    /** The orders a Featured posts card offers for posts it picks itself (issue 2003). */
    public const array ORDERS = [self::NEWEST, self::OLDEST, self::A_TO_Z, self::Z_TO_A];

    /** The order a nesting type's items are arranged in, for `<x-teme::items>`. */
    public const string MENU = 'menu';

    public function __construct(
        private ContentTypeRegistry $types,
        private RenderRecord $record,
        private PageLanguage $language,
        private TermTree $terms,
        private ShownItems $shown,
    ) {}

    /**
     * Returns the items the list may hold, unordered, or null for a type
     * that is unknown or not public, or a term that is gone.
     *
     * @param  bool  $unique  leaves out what the page shows already
     */
    public function query(string $type, ?string $termId = null, bool $unique = false): ?Builder
    {
        if (! $this->types->has($type) || ! $this->types->get($type)->public) {
            return null;
        }

        $query = ListingViews::inLanguage(ListingViews::archive([$type]), $this->language->stored());

        if ($termId !== null) {
            $taxonomy = DB::table('terms')->where('id', $termId)->value('taxonomy');
            $this->record->tag(PageTags::term($termId));

            if (! is_string($taxonomy)) {
                return null;
            }

            $this->record->tag(PageTags::filedUnder($taxonomy, $termId));
            // A category's subcategories too, as its own page lists them (issue 1891).
            $query = ListingViews::filedUnder($query, $this->terms->within($taxonomy, $termId));
        }

        $shown = $unique ? $this->shown->all() : [];

        return $shown === [] ? $query : $query->whereNotIn('contents.id', $shown);
    }

    /**
     * Returns the query in this order, which is always total; an unknown one is newest first.
     */
    public static function order(Builder $query, string $order): Builder
    {
        return match ($order) {
            self::OLDEST => $query->orderBy('contents.published_at')->orderBy('contents.id'),
            // The column's own collation sorts as people do, and an index holds it.
            self::A_TO_Z => $query->orderBy('contents.title')->orderBy('contents.id'),
            self::Z_TO_A => $query->orderByDesc('contents.title')->orderByDesc('contents.id'),
            self::MENU => $query->orderBy('contents.position')->orderBy('contents.id'),
            default => $query->orderByDesc('contents.published_at')->orderByDesc('contents.id'),
        };
    }

    /**
     * Returns the first IDs the query gives.
     *
     * @return list<string>
     */
    public static function ids(Builder $query, int $limit): array
    {
        return array_values($query->limit($limit)->pluck('contents.id')->map(fn (mixed $id): string => (string) $id)->all());
    }
}
