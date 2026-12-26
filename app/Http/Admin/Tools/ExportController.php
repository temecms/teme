<?php

/**
 * Tools › Export (issue 1372): what a copy of the site would weigh, asking
 * for one, and its download, for administrators alone.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools;

use App\Domain\Export\Operations\Input\RequestSiteCopyInput;
use App\Domain\Export\Operations\RequestSiteCopy;
use App\Domain\Export\SiteCopies\SiteCopies;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ExportController extends Controller
{
    /** Export's own address: the Tools page with the question open. */
    public function index(): RedirectResponse
    {
        return to_route('tools.index', ['copy' => 1]);
    }

    public function sizes(SiteCopies $copies): JsonResponse
    {
        return response()->json($copies->sizes());
    }

    public function store(Request $request, RequestSiteCopy $copy): RedirectResponse
    {
        $body = $request->validate(['part' => ['required', 'in:everything,writing']]);

        try {
            $copy->execute(new RequestSiteCopyInput($body['part'] === 'writing', (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Making your copy. The download comes to your inbox.')]);

        return back();
    }

    /** The copy as one ZIP, for whoever may take one, while it is kept. */
    public function download(Request $request, string $copy, SiteCopies $copies, SecurityLog $log): BinaryFileResponse|RedirectResponse
    {
        $path = $copies->until($copy) === null ? null : $copies->path($copy);

        if ($path === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('That copy is no longer on the server. Make another.')]);

            return to_route('tools.index');
        }

        $log->record(SecurityEventType::ExportDownloaded, context: ['copy' => $copy]);
        $site = Str::slug((string) parse_url((string) config('app.url'), PHP_URL_HOST)) ?: 'site';

        // A file is sent as public unless told otherwise, and no cache may keep this one.
        return response()->download($path, "{$site}-".date('Y-m-d', (int) filemtime($path)).'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->setPrivate();
    }
}
