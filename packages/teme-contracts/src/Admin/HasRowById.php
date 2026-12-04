<?php

/**
 * A plugin area that reads one record's row by its id, so core can check a
 * row's unavailable actions past the first pages of its table.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A plugin area that reads one row by its id. Implemented on the same class
 * as PluginArea. Core asks for it only to check a row action that the table's
 * first pages did not reach; a plugin without it keeps the paged check.
 * Null means no such row.
 *
 * @since 1.11.0
 */
interface HasRowById
{
    /**
     * The row for this record ID, or null when the record isn't there.
     *
     * @since 1.11.0
     */
    public function row(string $record, string $id, AreaContext $context): ?Row;
}
