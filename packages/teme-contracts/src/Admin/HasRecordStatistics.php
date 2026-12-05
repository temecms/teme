<?php

/**
 * A plugin area whose records have statistics of their own: one record's
 * figures and chart, on its Statistics tab.
 *
 * @package Teme
 * @since   1.15.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A plugin area whose records have statistics of their own, drawn on a
 * record's Statistics tab from the blocks declared under the record's
 * `statistics`. Implemented on the same class as PluginArea. Each read
 * gets the period in `$context->period`, runs under the area's time budget,
 * and may write nothing.
 *
 * @since 1.15.0
 */
interface HasRecordStatistics
{
    /**
     * This one record's figures for a figures block, `Figure` values by the
     * block's item id. An empty array shows a dash for each figure.
     *
     * @return array<string, Figure>
     *
     * @since 1.15.0
     */
    public function recordFigures(string $record, string $id, string $block, AreaContext $context): array;

    /**
     * This one record's chart for a chart block, its values by the block's
     * series id, and the earlier period's in `$compare`.
     *
     * @since 1.15.0
     */
    public function recordChart(string $record, string $id, string $block, AreaContext $context): Chart;
}
