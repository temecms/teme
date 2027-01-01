<?php

/**
 * Points Fortify at Teme's own screens and its password-reset Operation. The
 * sign-in limits themselves live in `SecurityServiceProvider`.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Users\Queries\FirstRun;
use App\Http\Admin\Auth\ThrottleSignIn;
use App\Http\Mcp\AskingApp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'canRemember' => app(SettingsReader::class)->int('security', 'session_remember_days') > 0,
            'status' => $request->session()->get('status'),
            'firstRun' => app(FirstRun::class)->needed(),
            'retryAfter' => self::retryAfter($request),
            'asking' => AskingApp::waiting($request)?->name,
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
            // "It works for 60 minutes": the reset link's own lifetime.
            'minutes' => (int) config('auth.passwords.'.config('fortify.passwords', 'users').'.expire', 60),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn (Request $request) => Inertia::render('auth/confirm-password', [
            'guards' => self::guardedPage($request->session()->get('url.intended')),
            'cancelUrl' => self::cancelUrl($request),
        ]));
    }

    /**
     * The name of the admin page the password is asked for, such as
     * "Security", from the address the person was going to; null for any
     * other page, whose lead then names none.
     */
    private static function guardedPage(mixed $intended): ?string
    {
        if (! is_string($intended) || $intended === '') {
            return null;
        }

        try {
            $name = app('router')->getRoutes()->match(Request::create($intended))->getName() ?? '';
        } catch (Throwable) {
            return null;
        }

        return match (true) {
            $name === 'security.edit' => __('Security'),
            $name === 'two-factor.edit' => __('Two-factor sign-in'),
            str_starts_with($name, 'tools.backups.') => __('Backups'),
            default => null,
        };
    }

    /**
     * Where Cancel leads: the page the person came from, or Home when that
     * was this page itself or nothing.
     */
    private static function cancelUrl(Request $request): string
    {
        $previous = url()->previous(route('dashboard'));

        return $previous === $request->url() ? route('dashboard') : $previous;
    }

    /**
     * Seconds until sign-in opens again, from the moment the throttle flashed for
     * this browser's last refused attempt; null when nothing was refused.
     */
    private static function retryAfter(Request $request): ?int
    {
        $at = $request->session()->get(ThrottleSignIn::RETRY_AT);

        if (! is_int($at)) {
            return null;
        }

        $seconds = $at - Date::now()->getTimestamp();

        return $seconds > 0 ? $seconds : null;
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
