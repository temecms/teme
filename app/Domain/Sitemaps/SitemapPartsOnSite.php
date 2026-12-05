<?php

/**
 * The parts of core's sitemap index as a plugin granted sitemaps reads them
 * (issue 585): what core lists now, and what Search and social hides.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Sitemaps;

use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\ListingTypes;
use App\Domain\Addresses\TypeArchives;
use App\Domain\Seo\TitlesAndListing;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapParts;
use Teme\Contracts\Sitemaps\SitemapPartsReader;

/**
 * Reads the parts of core's sitemap index for a plugin granted sitemaps:
 * those listed now, and those hidden from search engines, by the same rules
 * the parts' own providers keep.
 */
final readonly class SitemapPartsOnSite implements SitemapPartsReader
{
    public function __construct(
        private Sitemaps $sitemaps,
        private ContentTypeRegistry $types,
        private TaxonomyRegistry $taxonomies,
    ) {}

    public function listed(): SitemapParts
    {
        return $this->sitemaps->parts();
    }

    public function hidden(): SitemapParts
    {
        $addresses = AddressSettings::current();
        $names = [];

        foreach ($this->types->all() as $type) {
            if ($type->public && $addresses->hasPattern($type->key) && TitlesAndListing::hidesType($type->key)) {
                $names[] = ItemsSitemap::PREFIX.$type->key;
            }
        }

        foreach ($this->taxonomies->all() as $taxonomy) {
            if ($taxonomy->public && $addresses->hasBase($taxonomy->key) && ListingTypes::usingTaxonomy($taxonomy->key) !== [] && TitlesAndListing::hidesTaxonomy($taxonomy->key)) {
                $names[] = TermsSitemap::PREFIX.$taxonomy->key;
            }
        }

        $archives = array_keys(TypeArchives::shown());

        if ($archives !== [] && array_all($archives, fn (string $type): bool => TitlesAndListing::hidesArchive($type))) {
            $names[] = ArchivesSitemap::NAME;
        }

        if (ListingTypes::withArchive() !== [] && TitlesAndListing::hidesAuthors()) {
            $names[] = AuthorsSitemap::NAME;
        }

        return new SitemapParts(array_values(array_filter(array_map(Sitemaps::part(...), $names), fn (?SitemapPart $part): bool => $part !== null)));
    }
}
