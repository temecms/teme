<?php

/**
 * Signing in counts as confirming the password (issue 1813): the person has
 * just typed it. A browser signed in by "Remember me" typed nothing, so it
 * is asked at its first sensitive change.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth\Listeners;

use App\Domain\Support\Security\PasswordConfirmation;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class ConfirmPasswordAtSignIn
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        if (! $this->request->hasSession() || ! $guard instanceof SessionGuard || $guard->viaRemember()) {
            return;
        }

        PasswordConfirmation::note($this->request->session());
    }
}
