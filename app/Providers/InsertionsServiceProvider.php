<?php

/**
 * Registers article insertion points (I-064): the registry that collects
 * contributors, and the door plugins call when their rules change; and the
 * page insertions, drawn in core's placements.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Site\Document\Placements;
use App\Domain\Site\Insertions\CoreInsertionsChanged;
use App\Domain\Site\Insertions\InsertionOrigins;
use App\Domain\Site\Insertions\InsertionPoints;
use App\Domain\Site\Insertions\PageInsertions;
use App\Domain\Site\Insertions\PluginPlacements;
use App\Domain\Site\Insertions\Websites\MarkupWebsites;
use App\Domain\Site\Links\ArticleLinkAttributes;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Insertions\InsertionsChanged;

final class InsertionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(InsertionPoints::class);
        $this->app->scoped(InsertionOrigins::class);
        $this->app->scoped(CoreInsertionsChanged::class);
        $this->app->bind(InsertionsChanged::class, CoreInsertionsChanged::class);
        $this->app->scoped(PageInsertions::class);
        // One page's budget for the plugins asked about its links (docs/plans/plugin-sockets-3.md).
        $this->app->scoped(ArticleLinkAttributes::class);
        $this->app->tag([PluginPlacements::class], Placements::CONTRIBUTORS);
        // What plugins' markup named that nobody allowed, suggested after the answer is sent (issue 872).
        $this->app->scoped(MarkupWebsites::class);
        // Plugins found writing scripts straight into the page, kept on their rows after the answer is sent.
        $this->app->scoped(UndeclaredScripts::class);
    }

    public function boot(): void
    {
        $this->app->terminating(function (): void {
            if ($this->app->resolved(MarkupWebsites::class)) {
                $this->app->make(MarkupWebsites::class)->record();
            }

            if ($this->app->resolved(UndeclaredScripts::class)) {
                $this->app->make(UndeclaredScripts::class)->record();
            }
        });
    }
}
