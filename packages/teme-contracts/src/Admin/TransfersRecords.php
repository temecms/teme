<?php

/**
 * A plugin area that lets its records go to and come from a settings file.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A plugin area that exports its records and finds one by its natural key,
 * so Teme can carry them in a file (issue 966). Implemented on the same class
 * as PluginArea, and only for a record that declares `transfer` in its
 * manifest entry. Teme keeps the file, the checks, the preview and the
 * secrets; the plugin answers only what it stores. Writes still go through
 * PluginArea::save(), as every save does.
 *
 * @since next
 */
interface TransfersRecords
{
    /**
     * One page of a record's rows for a file, after the cursor $after (null for the first page).
     *
     * @since next
     */
    public function exportRecords(string $record, ?string $after): RecordPage;

    /**
     * The plugin's id for a record with this natural key, or null when no record has it.
     *
     * @since next
     */
    public function recordByKey(string $record, string $key): ?string;
}
