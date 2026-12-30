<?php

/**
 * Home: the person's own work first, then the site's figures, read through
 * Dashboard. It names no model.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Dashboard;

use App\Domain\Dashboard\Queries\Dashboard;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    /** What the page is given of Home, read together when any of it is asked for. */
    private const array HOME = ['panels', 'catalogue', 'layout', 'figures', 'mainType', 'create', 'gettingStarted', 'canQuickDraft', 'canUpload', 'searchEngines', 'updateNotice'];

    public function __invoke(Request $request, Dashboard $dashboard): Response
    {
        $viewer = $request->user();
        abort_if($viewer === null, 403);

        $home = null;
        $read = function () use (&$home, $dashboard, $viewer): array {
            return $home ??= $dashboard->forUser($viewer);
        };
        $props = [];

        foreach (self::HOME as $key) {
            $props[$key] = fn (): mixed => $read()[$key];
        }

        return Inertia::render('dashboard', [
            ...$props,
            // The Readers panel's 28 days, read only when its button asks: they add up far more rows than the week's.
            'month' => Inertia::optional(fn (): array => $dashboard->readers($viewer, 28)),
        ]);
    }
}
