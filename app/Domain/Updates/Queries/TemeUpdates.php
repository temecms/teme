<?php

/**
 * The update requests (I-3326), read from teme_updates: the one that is open, one by its ID, and the one the screen shows.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Updates\Requests\TemeUpdate;
use App\Domain\Updates\Requests\UpdateStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class TemeUpdates
{
    /** Days a finished update stays at the top of Tools › Updates. */
    public const int SHOWN_DAYS = 7;

    /**
     * Returns the request that waits or runs, or null when none does.
     */
    public function open(): ?TemeUpdate
    {
        $row = DB::table('teme_updates')->whereIn('status', [UpdateStatus::Requested->value, UpdateStatus::Running->value])->first();

        return $row === null ? null : TemeUpdate::fromRow($row);
    }

    /**
     * Returns the request with this ID, or null.
     */
    public function find(string $id): ?TemeUpdate
    {
        $row = DB::table('teme_updates')->where('id', $id)->first();

        return $row === null ? null : TemeUpdate::fromRow($row);
    }

    /**
     * When the updater last carried an update or a way back through to its end, or null.
     */
    public function lastDone(): ?CarbonImmutable
    {
        $at = DB::table('teme_updates')->where('status', UpdateStatus::Done->value)->max('finished_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at);
    }

    /**
     * How many minutes the last update or way back that went through took on this site, rounded up, or null before the first (issue 2006).
     */
    public function lastTook(): ?int
    {
        $row = DB::table('teme_updates')->where('status', UpdateStatus::Done->value)->whereNotNull('started_at')->whereNotNull('finished_at')->orderByDesc('finished_at')->first(['started_at', 'finished_at']);

        return $row === null ? null : max(1, (int) ceil(CarbonImmutable::parse((string) $row->started_at)->diffInSeconds(CarbonImmutable::parse((string) $row->finished_at)) / 60));
    }

    /**
     * Returns the open request, else the newest that ended within seven days and wasn't cancelled, else null.
     */
    public function latestShown(): ?TemeUpdate
    {
        $open = $this->open();

        if ($open !== null) {
            return $open;
        }

        $row = DB::table('teme_updates')
            ->where('status', '<>', UpdateStatus::Cancelled->value)
            ->where('finished_at', '>=', CarbonImmutable::now()->subDays(self::SHOWN_DAYS))
            ->orderByDesc('finished_at')
            ->first();

        return $row === null ? null : TemeUpdate::fromRow($row);
    }
}
