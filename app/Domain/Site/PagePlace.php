<?php

/**
 * Where on the site the page being drawn is (issue 1945): the addresses it
 * is under, for a menu to say which of its items the reader is inside. An
 * article is under its primary category and the ones above it, the pages
 * above it and its type's archive; a category under its parents; a page of
 * comments under its article's category. The home page is over everything,
 * so it is never named.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Languages\PageLanguage;
use App\Domain\Site\ViewModels\ArticleView;
use App\Domain\Site\ViewModels\CommentsPageView;
use App\Domain\Site\ViewModels\ItemLink;
use App\Domain\Site\ViewModels\ListingView;
use App\Domain\Site\ViewModels\TermLink;

final readonly class PagePlace
{
    public function __construct(private SiteAddresses $addresses, private Breadcrumbs $trail, private PageLanguage $language) {}

    /**
     * The site-relative addresses this page is under, its own among them:
     * a listing's later pages are inside its first.
     *
     * @param  object|null  $page  the page's view model, `$page` in its template; null for a view that isn't a page
     *
     * @return list<string>
     */
    public function above(?object $page): array
    {
        $addresses = match (true) {
            $page instanceof ArticleView => [$page->url, ...$this->term($page->kicker), ...array_map(fn (ItemLink $link): string => $link->url, $page->ancestors), $this->archive($page->type)],
            $page instanceof CommentsPageView => [$page->url, ...$this->term($page->kicker)],
            $page instanceof ListingView && $page->subject !== null => [(string) $page->subject->url, ...$this->term($page->subject->parent)],
            default => [],
        };
        $home = $this->trail->home($this->language->stored())->url;

        return array_values(array_unique(array_filter($addresses, fn (string $address): bool => $address !== '' && $address !== '/' && $address !== $home)));
    }

    /**
     * A term's address and those of the terms it is under.
     *
     * @return list<string>
     */
    private function term(?TermLink $term): array
    {
        return $term === null ? [] : [$term->url, ...array_map(fn (TermLink $above): string => $above->url, $term->ancestors())];
    }

    /** The type's archive page as a site-relative address, or '' when it has none. */
    private function archive(string $type): string
    {
        $address = $this->addresses->archives()[$type] ?? '';
        $root = rtrim(url('/'), '/');

        return str_starts_with($address, $root.'/') ? substr($address, strlen($root)) : '';
    }
}
