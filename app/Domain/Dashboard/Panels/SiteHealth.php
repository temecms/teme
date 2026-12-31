<?php

/**
 * The names of the checks Home's Site health lists as passing: those this
 * person may act on, one for each thing checked. Which of them has a problem
 * is the site status every screen has already, so no check is run twice
 * (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Status\StatusChecks;

final readonly class SiteHealth implements DashboardPanelData
{
    public function __construct(private StatusChecks $checks) {}

    public function isFor(HomeViewer $viewer): bool
    {
        return $this->checks->canAct($viewer->user);
    }

    public function data(HomeViewer $viewer): array
    {
        return ['checks' => $this->checks->namesFor($viewer->user)];
    }
}
