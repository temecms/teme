<?php

/**
 * The editor's link bubble asks here where a link by ID leads: its title, its
 * kind and its public address now, or an empty answer when there is none. It
 * reads only; nothing is changed.
 *
 * @package Teme
 * @since   1.15.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Contents\Queries\LinkSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LinkSummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json((object) (LinkSummary::of($request->string('href')->limit(200, '')->toString()) ?? []));
    }
}
