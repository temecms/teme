<?php

/**
 * The parts of core's sitemap index a plugin is offered: what core would
 * list now, after its own "hidden from search" rules.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Sitemaps;

/**
 * The parts of core's sitemap index ChoosesSitemapParts is offered, in the
 * index's order: what core would list now, after its own "hidden from
 * search" rules. A part core hides, or one with nothing to list, isn't
 * here.
 *
 * @since next
 */
final readonly class SitemapParts
{
    /**
     * @param  list<SitemapPart>  $parts
     *
     * @since next
     */
    public function __construct(
        public array $parts,
    ) {}

    /**
     * Each offered part's name, in the index's order.
     *
     * @return list<string>
     *
     * @since next
     */
    public function names(): array
    {
        return array_map(fn (SitemapPart $part): string => $part->name(), $this->parts);
    }
}
