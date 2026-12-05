<?php

/**
 * A sitemap provider whose children Search and social can hide: it names
 * those its hide boxes keep out now, by the same rules it lists them by.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Sitemaps;

/**
 * Names the children a provider leaves out now only because Search and
 * social hides them from search engines.
 */
interface HidesFromSearch
{
    /**
     * The children this provider would list, but for Search and social's hide boxes.
     *
     * @return list<string>
     */
    public function hiddenFromSearch(): array;
}
