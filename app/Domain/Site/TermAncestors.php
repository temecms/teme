<?php

/**
 * The categories each category on a page is under, read when a template
 * first asks for any one's, for every term linked so far at once: thirty
 * cards that each colour their section cost one walk up the tree, and a
 * page that never asks costs nothing (issue 1955). Kept for one request.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Site\ViewModels\TermLink;
use App\Domain\Taxonomy\Queries\TermTree;

final class TermAncestors
{
    /** @var array<string, true> the terms linked on the page and not yet looked up */
    private array $linked = [];

    /** @var array<string, list<TermLink>> */
    private array $read = [];

    public function __construct(private readonly TermTree $tree, private readonly ListingViews $listings) {}

    /**
     * Notes a term a page links to, so the first question looks them all up.
     *
     * @param  bool  $top  whether it is known to have no parent, so there is nothing to look up
     */
    public function linked(string $taxonomy, string $id, bool $top = false): void
    {
        if ($top) {
            $this->read[$id] = [];
        } elseif (! isset($this->read[$id]) && $this->tree->nests($taxonomy)) {
            $this->linked[$id] = true;
        }
    }

    /**
     * The terms this one is under, the top first; none for a top term, and
     * in a taxonomy whose terms don't nest.
     *
     * @return list<TermLink>
     */
    public function of(string $taxonomy, string $id): array
    {
        if (! $this->tree->nests($taxonomy)) {
            return [];
        }

        if (! isset($this->read[$id])) {
            $this->linked[$id] = true;
            $asked = array_map(strval(...), array_keys($this->linked));
            $this->linked = [];
            // Each term's own, from its parent up.
            $above = $this->tree->ancestorIds($asked);
            $links = $this->listings->termLinks(array_values(array_unique(array_merge(...array_values($above) ?: [[]]))));

            foreach ($asked as $one) {
                $this->read[$one] = array_values(array_filter(array_map(fn (string $up): ?TermLink => $links[$up] ?? null, array_reverse($above[$one] ?? []))));
            }
        }

        return $this->read[$id];
    }
}
