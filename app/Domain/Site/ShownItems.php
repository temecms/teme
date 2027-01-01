<?php

/**
 * The items on the page being drawn: the article itself, and every item a
 * list on it holds, from the lists chosen before the template runs to each
 * card and theme list as it is drawn. A list that leaves out what the page
 * shows already asks here, so a card and a theme's own list know of each
 * other (issues 1413 and 1910). Kept for one request.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

final class ShownItems
{
    /** @var array<string, true> */
    private array $ids = [];

    public function add(string ...$ids): void
    {
        foreach ($ids as $id) {
            $this->ids[$id] = true;
        }
    }

    /**
     * The IDs of every item the page shows so far.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return array_map(strval(...), array_keys($this->ids));
    }
}
