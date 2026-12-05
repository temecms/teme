<?php

/**
 * A plugin granted sitemaps that chooses which of core's sitemap parts the
 * index lists, or switches the sitemap off. It may only remove.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Sitemaps;

/**
 * A plugin granted sitemaps that chooses which of core's sitemap parts the
 * index lists, or switches the whole sitemap off, which also takes the
 * Sitemap line out of robots.txt. It is offered only what core would list
 * now, after core's own "hidden from search" rules, so it can never bring
 * back a part core hides. Plugins' own sitemaps aren't offered. Asked
 * within the sitemap's time budget; a plugin that throws or runs over is
 * passed over, and the sitemap stays as core lists it.
 *
 * @since 1.16.0
 */
interface ChoosesSitemapParts
{
    /**
     * Which of the offered parts to leave out, or whether to switch the
     * sitemap off. A name that wasn't offered changes nothing.
     *
     * @since 1.16.0
     */
    public function sitemapParts(SitemapParts $offered): SitemapChoice;
}
