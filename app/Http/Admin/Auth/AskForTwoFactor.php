<?php

/**
 * Fortify's two-factor step of sign-in, taken only by accounts that use it.
 * Fortify's own checks the password of every account here, and the next step
 * checks it again, so each sign-in cost two hashes made slow on purpose, and
 * ten at once queued behind each other (issue 1071). An account without
 * two-factor sign-in, or none by that address, goes on to the next step,
 * which checks the password, counts the failure and answers as before.
 *
 * @package Teme
 * @since   3.3.9
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth;

use App\Models\User;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

final class AskForTwoFactor extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next): mixed
    {
        $user = User::query()->where(Fortify::username(), (string) $request->string(Fortify::username()))->first(['id', 'two_factor_secret']);

        // With a secret, set up or half way, Fortify decides.
        return $user !== null && $user->two_factor_secret !== null
            ? parent::handle($request, $next)
            : $next($request);
    }
}
