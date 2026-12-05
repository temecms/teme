<?php

/**
 * Reads the parts of core's sitemap index, for a plugin granted sitemaps.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Sitemaps;

/**
 * Reads the parts of core's sitemap index, for a plugin granted sitemaps,
 * as on a settings page that chooses among them: what core lists now, and
 * what it leaves out because Settings › Search and social hides it from
 * search engines. Neither counts what a plugin leaves out.
 *
 * @since 1.16.0
 */
interface SitemapPartsReader
{
    /**
     * The parts core lists now, after its own "hidden from search" rules:
     * what ChoosesSitemapParts is offered.
     *
     * @since 1.16.0
     */
    public function listed(): SitemapParts;

    /**
     * The parts core leaves out because they are hidden from search
     * engines, whether or not it has anything to list.
     *
     * @since 1.16.0
     */
    public function hidden(): SitemapParts;
}
