<?php

/**
 * Figures (issue 609): the counting beacon's fragment at the end of public
 * pages, and the check that keeps Most read off without a source. Nothing is bound as a singleton; every class is built when asked.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Figures\Beacon\BeaconFragments;
use App\Domain\Figures\MostReadCheck;
use App\Domain\Settings\SettingsCheck;
use App\Domain\Site\Document\Placements;
use Illuminate\Support\ServiceProvider;

final class FiguresServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BeaconFragments::class], Placements::CONTRIBUTORS);
        $this->app->tag([MostReadCheck::class], SettingsCheck::TAG);
    }
}
