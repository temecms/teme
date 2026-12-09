<?php

/**
 * What core asks a figures provider: which items, which days, with or without a figure for each day.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * The question put to a figures provider.
 *
 * @since next
 */
final readonly class FiguresQuery
{
    /**
     * @param  list<FiguresItem>  $items  the items asked about, at most 100; empty asks for the whole site
     * @param  string  $from  the first day, as Y-m-d, on the site's clock
     * @param  string  $to  the last day, as Y-m-d, on the site's clock
     * @param  bool  $daily  whether to answer for each day as well as the total
     *
     * @since next
     */
    public function __construct(
        public array $items,
        public string $from,
        public string $to,
        public bool $daily = false,
    ) {}
}
