<?php

/**
 * The tree of a nesting type's items, such as the Pages tree: drawn from
 * TreeRows, and an item moved in it through PlaceContent (issue 57), whose
 * toast offers an Undo by the same route.
 *
 * @package Teme
 * @since   1.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Addresses\AddressPattern;
use App\Domain\Addresses\AddressSettings;
use App\Domain\Contents\Operations\Input\PlaceContentInput;
use App\Domain\Contents\Operations\PlaceContent;
use App\Domain\Contents\Queries\ContentPointers;
use App\Domain\Contents\Queries\TreeRows;
use App\Domain\Contents\Tree\SubtreeMoves;
use App\Domain\Contents\Tree\SubtreeWords;
use App\Domain\Types\ContentTypeRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ContentTreeController extends Controller
{
    /**
     * @since 1.2.0
     */
    public function show(Request $request, string $type, ContentTypeRegistry $types): Response
    {
        $contentType = $types->bySegment($type) ?? abort(404);
        abort_unless($contentType->hierarchical, 404);
        $addresses = AddressSettings::current();

        return Inertia::render('content/tree', [
            'type' => $type,
            'labels' => ['singular' => $contentType->singular, 'plural' => $contentType->plural],
            ...TreeRows::of($contentType->key),
            'most' => TreeRows::MOST,
            // As PlaceContent decides, so the tree never offers a move it would refuse.
            'canMove' => $request->user()?->can($contentType->ability('edit.any')) === true,
            // Whether "Move under…" can show the new address before the move.
            'addressFollows' => $addresses->hasPattern($contentType->key) && str_contains($addresses->pattern($contentType->key)->toString(), '{'.AddressPattern::PARENT.'}/{slug}/'),
        ]);
    }

    /**
     * Puts the item under another, or at the top, in its place there.
     *
     * @since 5.0.0
     */
    public function place(Request $request, string $type, string $content, ContentTypeRegistry $types, ContentPointers $pointers, PlaceContent $place, SubtreeMoves $moves, SubtreeWords $words): RedirectResponse
    {
        $contentType = $types->bySegment($type);
        abort_unless($contentType !== null && ($pointers->forIds([$content])[$content]['type'] ?? null) === $contentType->key, 404);

        try {
            $placed = $place->execute(new PlaceContentInput(
                contentId: $content,
                parentId: $request->filled('parent') ? $request->string('parent')->toString() : null,
                after: $request->filled('after') ? $request->string('after')->toString() : PlaceContentInput::LAST,
                actorId: (string) $request->user()?->getAuthIdentifier(),
            ));
        } catch (ValidationException $refused) {
            // A drag has no field to say it under.
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back(fallback: route('content.tree', ['type' => $type]));
        }

        $toast = ['type' => 'success', 'message' => $words->placed($placed, $moves->all())];

        if (! $request->boolean('undo')) {
            $toast['undo'] = [
                'href' => route('content.place', ['type' => $type, 'content' => $content], false),
                'data' => ['parent' => $placed->wasUnder ?? '', 'after' => $placed->wasAfter, 'undo' => true],
            ];
        }

        Inertia::flash('toast', $toast);

        return back(fallback: route('content.tree', ['type' => $type]));
    }
}
