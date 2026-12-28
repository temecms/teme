<?php

/**
 * Laravel's session, left as it was by a request that only looks something
 * up. A screen asks for lists and matches in the background; each of those
 * requests would write the whole session back as it ended, over a save made
 * meanwhile, whose message was then lost (issue 1923). One that changes the
 * session, such as a passkey's challenge, is written as ever.
 *
 * @package Teme
 * @since   4.12.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as LaravelStartSession;
use Illuminate\Support\Arr;

final class StartSession extends LaravelStartSession
{
    /** Where a lookup's session, as it began, is kept until it ends. */
    private const string BEGAN = 'teme.session-began';

    /** What every request writes by itself: when the person was last seen, and the page before. */
    private const array OWN = ['auth.last_seen_at', '_previous'];

    /**
     * @param  Session  $session
     */
    protected function startSession(Request $request, $session): Session
    {
        $started = parent::startSession($request, $session);

        if ($request->isMethod('GET') && $request->expectsJson() && ! $request->headers->has('X-Inertia')) {
            $request->attributes->set(self::BEGAN, self::contents($started));
        }

        return $started;
    }

    /**
     * @param  Request  $request
     */
    protected function saveSession($request): void
    {
        if ($request->attributes->has(self::BEGAN) && $request->attributes->get(self::BEGAN) === self::contents($request->session())) {
            return;
        }

        parent::saveSession($request);
    }

    /**
     * @return array<string, mixed>
     */
    private static function contents(Session $session): array
    {
        return Arr::except($session->all(), self::OWN);
    }
}
