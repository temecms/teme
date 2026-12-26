<?php

/**
 * Finds and shows backups for a browser that proved its setup code.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth;

use App\Domain\Backups\Operations\FindSiteBackups;
use App\Domain\Backups\Operations\Input\FindSiteBackupsInput;
use App\Domain\Backups\Operations\Input\StartSiteMoveInput;
use App\Domain\Backups\Operations\StartSiteMove;
use App\Domain\Backups\SiteMoves;
use App\Domain\Users\Queries\FirstRun;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class BringSiteController extends Controller
{
    public function __construct(private readonly FirstRun $firstRun, private readonly SiteMoves $moves) {}

    public function show(Request $request): Response
    {
        $id = $this->moves->authorizedId(self::token($request));
        $record = $id === null ? [] : $this->moves->read($id);
        $retry = $request->boolean('retry') && ($record['state'] ?? null) === 'failed';
        $change = $request->boolean('change');
        $review = $request->boolean('review');

        if ($id === null) {
            return $this->firstRun->needed() ? to_route('first-run.show') : $this->alreadySetUp();
        }

        if (isset($record['state']) && ! $retry && ! $change && ! $review) {
            return to_route('first-run.bring.progress');
        }

        if (! $this->moves->isRetry($id) && ! $this->moves->isPromotion($id) && ! $this->firstRun->needed()) {
            return $this->alreadySetUp();
        }

        $backups = $change || $retry ? [] : $this->moves->backups($id);

        $page = $backups === []
            ? Inertia::render('auth/find-backup', ['location' => $record['location'] ?? [], 'retry' => $retry])
            : Inertia::render('auth/check-backup', [
                'backups' => $this->moves->isPromotion($id) ? array_slice($backups, 0, 1) : $backups,
                'promotion' => $this->moves->isPromotion($id),
                // A move that stopped keeps what the person chose for it; a new one starts as a copy (issue 1246).
                'chosen' => is_bool($record['copy'] ?? null) ? ($record['copy'] ? 'copy' : 'real') : 'copy',
            ]);

        return MoveCookie::renew($page->toResponse($request), $this->moves, $id, self::token($request));
    }

    public function find(Request $request, FindSiteBackups $find): RedirectResponse
    {
        $token = self::token($request);
        $id = $this->moves->authorizedId($token);

        if ($id === null) {
            return to_route('first-run.show');
        }

        if (! $this->moves->isRetry($id) && ! $this->moves->isPromotion($id) && ! $this->firstRun->needed()) {
            return $this->alreadySetUp();
        }

        $this->countAttempts($id, (string) $request->ip());

        // Providers show their address without https://, as s3.us-west-004.backblazeb2.com; it is added here (issue 1247).
        $endpoint = trim((string) $request->input('endpoint', ''));

        if ($endpoint !== '' && preg_match('#^[a-z][a-z0-9+.-]*://#i', $endpoint) !== 1) {
            $request->merge(['endpoint' => 'https://'.$endpoint]);
        }

        /** @var array<string, string|null> $source */
        $source = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
            'bucket' => ['required', 'string', 'max:63'],
            'folder' => ['nullable', 'string', 'max:500'],
            'region' => ['nullable', 'string', 'max:50'],
            'access_key_id' => ['required', 'string', 'max:1024'],
            'secret_access_key' => ['required', 'string', 'max:4096'],
            'recovery_key' => ['required', 'string', 'max:128'],
        ]);

        try {
            $find->execute(new FindSiteBackupsInput($token, $source));
        } catch (AuthorizationException) {
            return to_route('first-run.show');
        }

        $record = $this->moves->read($id);

        if ($request->boolean('retry') && ($record['state'] ?? null) === 'failed') {
            app(StartSiteMove::class)->execute(new StartSiteMoveInput($token, (string) $record['backup'], (bool) $record['copy']));

            return to_route('first-run.bring.progress');
        }

        return to_route('first-run.bring.show', ($record['state'] ?? null) === 'failed' ? ['review' => 1] : []);
    }

    public function start(Request $request, StartSiteMove $start): RedirectResponse
    {
        $token = self::token($request);

        if ($this->moves->authorizedId($token) === null) {
            return to_route('first-run.show');
        }

        $choice = $request->validate([
            'backup' => ['required', 'string', 'max:128'],
            'site_role' => ['required', 'in:copy,real'],
        ]);

        $start->execute(new StartSiteMoveInput($token, $choice['backup'], $choice['site_role'] === 'copy'));

        return to_route('first-run.bring.progress');
    }

    private function countAttempts(string $id, string $address): void
    {
        $wait = 0;

        foreach (['move:'.$id, 'address:'.$address] as $scope) {
            foreach ([60 => 5, 3600 => 20] as $period => $limit) {
                $key = "backup-search:{$scope}:{$period}";

                if (RateLimiter::hit($key, $period) > $limit) {
                    $wait = max($wait, RateLimiter::availableIn($key));
                }
            }
        }

        if ($wait > 0) {
            throw ValidationException::withMessages([
                'place' => __('Too many tries. Wait :seconds seconds, then try again.', ['seconds' => (string) $wait]),
            ]);
        }
    }

    private static function token(Request $request): string
    {
        $token = $request->cookie(SiteMoves::COOKIE);

        return is_string($token) ? $token : '';
    }

    private function alreadySetUp(): RedirectResponse
    {
        return to_route('login')->with('status', __('This site is already set up. Sign in to continue.'));
    }
}
