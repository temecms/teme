<?php

/**
 * A plugin that counts page views itself: core's beacon hands it each one (docs/guides/developers/plugins/figures.md).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * Told of each page view the counting beacon sends, after the response.
 * Declared with contributes.figures.beacon; the plugin keeps its own counts.
 *
 * @since next
 */
interface HandlesFigureHits
{
    /**
     * Records one page view. Core has already checked the path's signature and left out signed-in people, prefetches and visitors who asked not to be tracked.
     *
     * @since next
     */
    public function hit(FigureHit $hit): void;
}
