<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use Teme\Contracts\Updates\HasPartHealth;
use Teme\Contracts\Updates\PartHealth;

/**
 * FakeUpdaterPlatform for a driver that can read each part's health, which is Healthy unless the test says.
 */
final class FakeUpdaterPlatformWithHealth extends FakeUpdaterPlatform implements HasPartHealth
{
    /** @var array<string, PartHealth> keyed by part */
    public array $health = [];

    /** How many times health() was read, so a test can hold it to once a pass. */
    public int $healthReads = 0;

    public function health(): array
    {
        $this->healthReads++;

        $all = [];

        foreach (['web', 'worker', 'worker-long', 'scheduler'] as $part) {
            $all[$part] = $this->health[$part] ?? PartHealth::Healthy;
        }

        return $all;
    }
}
