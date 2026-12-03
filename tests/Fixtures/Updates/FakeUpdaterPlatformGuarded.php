<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use Teme\Contracts\Updates\GuardsUpdate;

/**
 * FakeUpdaterPlatform for a driver that checks the host before anything changes.
 */
final class FakeUpdaterPlatformGuarded extends FakeUpdaterPlatform implements GuardsUpdate
{
    /** What refusal() answers; null lets the update begin. */
    public ?string $refusal = null;

    /** What staleUpdater() answers. */
    public ?string $stale = null;

    public function refusal(string $from, string $to): ?string
    {
        return $this->refusal;
    }

    public function staleUpdater(string $from, string $running): ?string
    {
        return $this->stale;
    }
}
