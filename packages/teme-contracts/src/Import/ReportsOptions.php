<?php

/**
 * A plugin importer that answers how it took its options, so the run's
 * report has a row for them.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Import;

/**
 * A plugin's importer may also implement this beside WordPressImporter. When
 * it does, Teme calls optionsOutcome() instead of options(), once a run, and
 * the report shows its answer as the plugin's row for its settings: brought,
 * skipped or failed, with the sentence it gave.
 *
 * @since 1.20.0
 */
interface ReportsOptions
{
    /**
     * Called once per run, before any record, in place of
     * WordPressImporter::options(), with the same arguments. Whatever it
     * throws is reported as a failure, and the run goes on.
     *
     * @param  array<string, mixed>  $options
     *
     * @since 1.20.0
     */
    public function optionsOutcome(array $options, ImportScope $scope): ImportOutcome;
}
