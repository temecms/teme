<?php

/**
 * One item's, or the site's, views and visitors for a span of days.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * The numbers for one item, or for the whole site.
 *
 * @since 1.23.0
 */
final readonly class ItemFigures
{
    /**
     * @param  int  $views  page views over the whole span
     * @param  int|null  $visitors  distinct visitors over the whole span, or null when the provider doesn't know
     * @param  array<string, int>  $daily  views for each day, keyed by Y-m-d; empty unless the query asked for days
     * @param  array<string, int>  $dailyVisitors  visitors for each day, keyed by Y-m-d; empty when the provider doesn't know
     *
     * @since 1.23.0
     */
    public function __construct(
        public int $views,
        public ?int $visitors = null,
        public array $daily = [],
        public array $dailyVisitors = [],
    ) {}
}
