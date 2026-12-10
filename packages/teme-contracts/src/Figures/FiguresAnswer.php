<?php

/**
 * A figures provider's answer: its numbers by item, or for the site, and how current they are.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * The answer to a FiguresQuery.
 *
 * @since 1.23.0
 */
final readonly class FiguresAnswer
{
    /**
     * @param  array<string, ItemFigures>  $items  figures by item ID, for the items it has any for
     * @param  ItemFigures|null  $site  the whole site's figures, answered when the query named no items
     * @param  string  $asOf  the moment the numbers are current to, as an ISO 8601 time
     * @param  FiguresFreshness  $freshness  how late numbers usually are
     *
     * @since 1.23.0
     */
    public function __construct(
        public array $items,
        public ?ItemFigures $site,
        public string $asOf,
        public FiguresFreshness $freshness = FiguresFreshness::Minutes,
    ) {}
}
