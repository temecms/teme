<?php

/**
 * The content lists' Keyword column: each item's target keyword.
 *
 * @package teme/seo
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Columns;

use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRows;
use Teme\Seo\Storage\ItemIndex;

final readonly class KeywordColumn implements ListColumn
{
    public function __construct(private ItemIndex $index) {}

    /**
     * Returns each row's target keyword, or None, by its ID; an item the
     * index hasn't read has no cell.
     */
    public function cells(ListRows $rows): array
    {
        return array_map(
            fn (string $keyword): Cell => Cell::text($keyword === '' ? __('None') : $keyword),
            $rows->ids() === [] ? [] : $this->index->keywords($rows->ids()),
        );
    }
}
