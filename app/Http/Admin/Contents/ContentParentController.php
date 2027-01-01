<?php

/**
 * Under: the page a page sits beneath (issue 57), for the editor's row and
 * Quick edit's: what may be chosen, found by typing, and the editor's change,
 * made at once and outside any revision, as the address is.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Contents\Operations\Input\PlaceContentInput;
use App\Domain\Contents\Operations\PlaceContent;
use App\Domain\Contents\Queries\ContentPointers;
use App\Domain\Contents\Queries\EditorSession;
use App\Domain\Contents\Queries\ParentChoices;
use App\Domain\Contents\Tree\SubtreeMoves;
use App\Domain\Contents\Tree\SubtreeWords;
use App\Domain\Types\ContentTypeRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ContentParentController extends Controller
{
    /**
     * @since 5.0.0
     */
    public function index(Request $request, string $content, ContentPointers $pointers, ContentTypeRegistry $types, ParentChoices $choices): JsonResponse
    {
        $type = $pointers->forIds([$content])[$content]['type'] ?? abort(404);

        abort_unless($types->get($type)->hierarchical, 404);
        // As PlaceContent decides: nobody else has a use for the list.
        abort_unless($request->user()?->can($types->ability($type, 'edit.any')) === true, 403);

        return response()->json($choices->for($content, $request->string('q')->toString()));
    }

    /**
     * Puts the item under `parent`, last there; empty for the top level. A
     * refusal is a 422 whose message says why. The answer carries the
     * address, which follows the parent.
     *
     * @since 5.0.0
     */
    public function store(Request $request, string $content, PlaceContent $place, SubtreeMoves $moves, SubtreeWords $words): JsonResponse
    {
        $actorId = (string) $request->user()?->getAuthIdentifier();

        $placed = $place->execute(new PlaceContentInput(
            contentId: $content,
            parentId: $request->filled('parent') ? $request->string('parent')->toString() : null,
            after: PlaceContentInput::LAST,
            actorId: $actorId,
        ));
        $after = EditorSession::for($content, $actorId);

        return response()->json([
            'message' => $words->placed($placed, $moves->all()),
            'addressPattern' => $after?->addressPattern,
            'url' => $after?->url,
        ]);
    }
}
