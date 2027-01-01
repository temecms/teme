<?php

/**
 * What fills one of core's own panels on Home that draws more than rows,
 * such as Needs you: a few bounded reads, for one person.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard;

interface DashboardPanelData
{
    /**
     * Whether the panel is for this person at all, on Home or in Add a panel.
     */
    public function isFor(HomeViewer $viewer): bool;

    /**
     * What the panel's component draws, as plain values. Moments are ISO
     * 8601, which the page words on the site's clock.
     *
     * @return array<string, mixed>
     */
    public function data(HomeViewer $viewer): array;
}
