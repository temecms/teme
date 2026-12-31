<?php

/**
 * One page view the beacon reported.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * What core tells a plugin about a counted view: no cookie, no address.
 *
 * @since 1.23.0
 */
final readonly class FigureHit
{
    /**
     * @param  string  $path  the page's path, as the page signed it
     * @param  string|null  $itemId  the item the page shows, when it shows one
     * @param  string  $at  when the view arrived, as an ISO 8601 time
     * @param  string|null  $visitor  since 1.43.0: a code for the reader, the same on every page they open that day on the site's clock and another the next day; it can't be traced to anyone, and is null when the reader's address isn't known
     *
     * @since 1.23.0
     */
    public function __construct(
        public string $path,
        public ?string $itemId,
        public string $at,
        public ?string $visitor = null,
    ) {}
}
