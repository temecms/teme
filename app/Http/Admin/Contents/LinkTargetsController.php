<?php

/**
 * The editor's link popover, a menu and a redirect ask here for articles to
 * lead to, by title or address. It reads only; nothing is changed.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Contents\Queries\LinkTargets;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LinkTargetsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $types = array_values(array_filter((array) $request->query('types', []), is_string(...)));

        $query = $request->string('q')->limit(2000, '')->toString();

        return response()->json($request->boolean('each')
            ? LinkTargets::ofEachType($query, types: $types, person: $request->user())
            : LinkTargets::search($query, types: $types, person: $request->user()));
    }
}
