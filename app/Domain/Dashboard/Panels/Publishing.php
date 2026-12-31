<?php

/**
 * How much of the main type is published: this week, last week and the six
 * before, Monday to Sunday on the site's clock. It counts eight weeks of one
 * index, so the size of the archive doesn't matter; the totals under it are
 * the site's figures, which Home has already (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Dashboard\MainType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final readonly class Publishing implements DashboardPanelData
{
    private const int WEEKS = 8;

    public function __construct(private SettingsReader $settings) {}

    public function isFor(HomeViewer $viewer): bool
    {
        return $viewer->types('create') !== [];
    }

    public function data(HomeViewer $viewer): array
    {
        $zone = $this->settings->string('general', 'timezone');
        $now = CarbonImmutable::now($zone);
        $first = $now->startOfWeek(CarbonImmutable::MONDAY)->subWeeks(self::WEEKS - 1);
        $counted = collect(DB::select(
            "SELECT to_char(date_trunc('week', published_at AT TIME ZONE ?), 'YYYY-MM-DD') AS week, count(*) AS published
             FROM contents
             WHERE type = ? AND status = 'published' AND deleted_at IS NULL AND published_at >= ? AND published_at <= ?
             GROUP BY 1",
            [$zone, MainType::get()->key, $first->utc(), $now->utc()],
        ))->pluck('published', 'week');
        $weeks = [];

        for ($week = 0; $week < self::WEEKS; $week++) {
            $weeks[] = (int) ($counted[$first->addWeeks($week)->toDateString()] ?? 0);
        }

        return ['weeks' => $weeks];
    }
}
