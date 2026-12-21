<?php

/**
 * Serves a move's progress to its token holder while the restore replaces
 * sessions and the database. The response carries no stored credentials.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth;

use App\Domain\Backups\SiteMoves;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SiteMoveProgressController extends Controller
{
    public function __invoke(Request $request, SiteMoves $moves): Response|RedirectResponse|JsonResponse
    {
        $token = $request->cookie(SiteMoves::COOKIE);
        $id = $moves->authorizedId(is_string($token) ? $token : null);
        $record = $id === null ? [] : $moves->read($id);

        if (! isset($record['state'])) {
            return $request->wantsJson()
                ? response()->json([], 404, ['Cache-Control' => 'no-store'])
                : to_route('first-run.show');
        }

        $progress = [
            'state' => $record['state'],
            'step' => $record['step'],
            'message' => $record['message'] ?? null,
            'copy' => $record['copy'],
            'summary' => is_array($record['summary'] ?? null) && $record['summary'] !== [] ? $record['summary'] : null,
        ];

        if ($request->wantsJson()) {
            return response()->json($progress, headers: ['Cache-Control' => 'no-store']);
        }

        return Inertia::render('auth/bring-progress', ['progress' => $progress]);
    }
}
