<?php

/**
 * Starts Select all matching from a content list (I-143): the action and the list's filters, through StartBulkRun, which refuses what the tab can't take in words the bar shows. It changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Contents\BulkRunWords;
use App\Domain\Contents\Operations\Input\StartBulkRunInput;
use App\Domain\Contents\Operations\StartBulkRun;
use App\Domain\Types\ContentTypeRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class BulkMatchingController extends Controller
{
    public function __invoke(Request $request, string $type, StartBulkRun $start, BulkRunWords $words): RedirectResponse
    {
        $contentType = app(ContentTypeRegistry::class)->bySegment($type) ?? abort(404);

        $validated = $request->validate([
            'action' => ['required', 'string'],
            'filters' => ['sometimes', 'array'],
            'changes' => ['sometimes', 'array'],
            'undoes' => ['sometimes', 'string'],
        ]);

        // Its ValidationException goes back to the bar under `action`, and its AuthorizationException is a 403.
        $started = $start->execute(new StartBulkRunInput(
            $contentType->key,
            (string) $validated['action'],
            $validated['filters'] ?? [],
            (string) $request->user()?->getAuthIdentifier(),
            $validated['changes'] ?? null,
            $validated['undoes'] ?? null,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => $words->started($started['label'])]);

        return back(fallback: route('content.index', ['type' => $type]));
    }
}
