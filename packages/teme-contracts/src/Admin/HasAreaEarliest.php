<?php

/**
 * A plugin area that says when its data begins, so core can offer "All time".
 *
 * @package Teme
 * @since   1.15.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A plugin area that says when its data begins, so core can offer the "All
 * time" period from that day to today. Implemented on the same class as
 * PluginArea. Without it, or when it answers null, "All time" isn't offered.
 *
 * @since 1.15.0
 */
interface HasAreaEarliest
{
    /**
     * The first day the plugin has data for, as Y-m-d in the site's time
     * zone ($context->timezone), or null when it has none yet. Read like any
     * other read: under the time budget, and nothing may be written.
     *
     * @since 1.15.0
     */
    public function earliest(AreaContext $context): ?string;
}
