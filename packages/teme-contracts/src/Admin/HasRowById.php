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
 * as PluginArea. Core asks for it to check a row action, and for the buttons
 * a record's own page offers: which it can't do now, and the choices of one
 * that has some. A plugin without it keeps the paged check, and its page
 * shows every button. Null means no such row.
 *
 * @since 1.11.0
 * @since 1.41.0 asked for a record's own page too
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
