<?php

/**
 * POST /_teme/hit: one counted page view from the beacon. It answers 204 to everyone and does its work after the response, and only for a path its page signed.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Site;

use App\Domain\Cache\SignedInMarker;
use App\Domain\Figures\Beacon\Beacon;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class FigureHitController extends Controller
{
    public function __invoke(Request $request, Beacon $beacon): Response
    {
        $path = $request->input('p');
        $signature = $request->input('s');
        $item = $request->input('i');
        $itemId = is_string($item) && preg_match('/^[0-9a-z]{26}$/D', $item) === 1 ? $item : null;

        if (! is_string($path) || ! is_string($signature) || strlen($path) > 2048 || ! Beacon::valid($path, $itemId, $signature)) {
            return response('', 204);
        }

        // Counted for no one who is signed in, asked not to be tracked, or whose browser fetched the page ahead of time.
        if (SignedInMarker::present($request)
            || $request->headers->get('DNT') === '1'
            || $request->headers->get('Sec-GPC') === '1'
            || in_array(strtolower((string) ($request->headers->get('Sec-Purpose') ?? $request->headers->get('Purpose'))), ['prefetch', 'prefetch;prerender'], true)) {
            return response('', 204);
        }

        // After the response has gone: the reader never waits on the provider.
        $ip = $request->ip();
        $browser = $request->userAgent();
        app()->terminating(fn () => $beacon->deliver($path, $itemId, $ip, $browser));

        return response('', 204);
    }
}
