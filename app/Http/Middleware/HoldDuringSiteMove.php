<?php

/**
 * Keeps a half-restored site closed between attempts, when Laravel's
 * maintenance flag has to be down for the long queue to accept a retry.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Backups\SiteMoves;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class HoldDuringSiteMove
{
    public function __construct(private SiteMoves $moves) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin/setup/bring', 'admin/setup/bring/*', 'up')
            || app()->maintenanceMode()->active() || ! $this->moves->holdsSite()) {
            return $next($request);
        }

        return new Response(__('This site is being set up and will open soon.'), 503, [
            'Cache-Control' => 'no-store',
            'Retry-After' => '60',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
