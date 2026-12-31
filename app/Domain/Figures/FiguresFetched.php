<?php

/**
 * What one ask of the figures provider brought back, read before the sync's transaction opens so a slow provider never holds a lock.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures;

use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\ItemFigures;

final readonly class FiguresFetched
{
    /**
     * @param  string  $plugin  the provider's code
     * @param  string  $from  first day asked, Y-m-d
     * @param  string  $to  last day asked, Y-m-d
     * @param  bool  $failed  whether the provider failed, was too slow or answered with nonsense
     * @param  ItemFigures|null  $site  the whole site's figures
     * @param  array<string, ItemFigures>  $items  figures by item ID
     * @param  string|null  $asOf  the provider's as-of time, ISO 8601
     * @param  list<string>  $asked  the IDs of the items asked about
     * @param  string|null  $clearedAt  when the figures had last been cleared as the ask began, as the database says it
     */
    public function __construct(
        public string $plugin,
        public string $from,
        public string $to,
        public bool $failed,
        public ?ItemFigures $site = null,
        public array $items = [],
        public ?string $asOf = null,
        public FiguresFreshness $freshness = FiguresFreshness::Minutes,
        public array $asked = [],
        public ?string $clearedAt = null,
    ) {}
}
