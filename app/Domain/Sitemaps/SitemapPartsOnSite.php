<?php

/**
 * The parts of core's sitemap index as a plugin granted sitemaps reads them:
 * what core lists now, and what Search and social hides.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Sitemaps;

use Teme\Contracts\Sitemaps\SitemapParts;
use Teme\Contracts\Sitemaps\SitemapPartsReader;

/**
 * Reads the parts of core's sitemap index for a plugin granted sitemaps:
 * those listed now, and those hidden from search engines, as the parts' own
 * providers read Search and social.
 */
final readonly class SitemapPartsOnSite implements SitemapPartsReader
{
    public function __construct(private Sitemaps $sitemaps) {}

    public function listed(): SitemapParts
    {
        return $this->sitemaps->parts();
    }

    public function hidden(): SitemapParts
    {
        return $this->sitemaps->hiddenFromSearch();
    }
}
