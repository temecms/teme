<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use Teme\Contracts\Updates\HasUpdaterOfItsOwn;

/**
 * FakeUpdaterPlatform for a host that runs the updater as a service of its own.
 */
final class FakeUpdaterPlatformWithUpdater extends FakeUpdaterPlatform implements HasUpdaterOfItsOwn
{
    /** Whether the host runs the updater apart from the site. */
    public bool $apart = true;

    public function hasUpdaterOfItsOwn(): bool
    {
        return $this->apart;
    }

    public function startUpdater(string $version, string $title): void
    {
        $this->calls[] = "startUpdater {$version}";
    }
}
