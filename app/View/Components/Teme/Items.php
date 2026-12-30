<?php

/**
 * `<x-teme::items type="docs" :limit="20" />`: a type's published items,
 * listed from any template without a region, each as a listing item (title,
 * address, excerpt, image, authors and fields). The page records the list
 * as it does any listing, so adding or taking off an item sets it aside.
 *
 * @package Teme
 * @since   1.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Site\ListingViews;
use App\Domain\Site\TypeItems;
use App\Domain\Site\ViewModels\ListingItem;
use App\Domain\Site\ViewModels\TermLink;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::items type="docs" :limit="20" />`: a public type's published
 * items in the page's language, newest first unless `order` says otherwise,
 * at most 100. `:term` keeps those filed under one category or tag, and
 * `unique` leaves out what the page shows already. With
 * `partial="partials.doc-list"` the theme's own partial draws them, given
 * `$items` and `$term`; without it a plain list of links is drawn. Nothing
 * for a type that is unknown or not public, or a term that is gone.
 */
final class Items extends Component
{
    /** The most items one list holds. */
    public const int MOST = 100;

    /** @var list<ListingItem> */
    public array $items = [];

    /** The term the list is filed under, for a heading that links to it; null when it isn't narrowed to one. */
    public ?TermLink $term = null;

    /**
     * @param  string  $type  the type's key
     * @param  int  $limit  how many items, from 1 to 100
     * @param  string  $order  `newest` (the default), `oldest`, `a-z`, `z-a`, or `menu` for the order a hierarchical type's items are arranged in
     * @param  string|null  $partial  the theme's own view to draw them with, such as `partials.doc-list`
     * @param  TermLink|string|null  $term  only items filed under this category or tag, or one under it: a link as a setting or an item gives it, or the term's ID
     * @param  bool  $unique  leaves out what the page shows already, and takes the next ones in its place
     */
    public function __construct(
        ListingViews $listings,
        TypeItems $picks,
        public string $type,
        public int $limit = 10,
        public string $order = TypeItems::NEWEST,
        public ?string $partial = null,
        TermLink|string|null $term = null,
        bool $unique = false,
    ) {
        $termId = $term instanceof TermLink ? $term->id : $term;
        $query = $termId === '' || ($term !== null && $termId === null) ? null : $picks->query($type, $termId, $unique);

        if ($query === null) {
            return;
        }

        app(RenderRecord::class)->tag(PageTags::listOf($type));
        $this->term = is_string($term) ? $listings->term($term) : $term;
        $this->items = $listings->items(TypeItems::ids(TypeItems::order($query, $order), max(1, min(self::MOST, $limit))));
    }

    public function render(): View
    {
        return view('teme::components.items');
    }
}
