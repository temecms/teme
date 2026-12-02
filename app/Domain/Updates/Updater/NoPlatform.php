<?php

/**
 * The platform when none is set up: every call refuses, saying to update by hand.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Updater;

use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\GuardsUpdate;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\UpdaterPlatform;

final class NoPlatform implements GuardsUpdate, UpdaterPlatform
{
    /** What every call says. */
    public const string SENTENCE = 'No platform is set up for the updater. Update by hand: see Tools › Updates, How to update.';

    public function name(): string
    {
        return 'No platform';
    }

    public function start(string $version, string $title, ?string $replacing = null): string
    {
        throw new PlatformRefused(self::SENTENCE);
    }

    public function deployment(?string $id = null): ?Deployment
    {
        throw new PlatformUnreadable(self::SENTENCE);
    }

    public function check(): ?string
    {
        return null;
    }

    public function settings(): array
    {
        return [];
    }

    public function refusal(string $from, string $to): string
    {
        return self::SENTENCE;
    }

    public function staleUpdater(string $from, string $running): ?string
    {
        return null;
    }
}
