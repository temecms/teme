<?php

/**
 * Tells the plugins that listen when a person signs in, fails to sign in
 * or signs out. Laravel's and Fortify's own authentication events start it,
 * and the plugins are told after the answer is sent, so a listener never
 * holds sign-in up and one that fails changes nothing for the person.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Listeners;

use App\Domain\Hooks\HookDispatcher;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Teme\Contracts\Hooks\Notification;
use Teme\Contracts\People\PersonSignedIn;
use Teme\Contracts\People\PersonSignedOut;
use Teme\Contracts\People\SignInFailed;
use Throwable;

/**
 * A hook carries an account ID and an address, and for a failure its kind;
 * never an email, a password or what was typed. Nothing is built when no
 * plugin listens.
 */
final class AnnounceSignIns
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
            Logout::class => 'onLogout',
        ];
    }

    public function onLogin(Login $event): void
    {
        $person = (string) $event->user->getAuthIdentifier();

        $this->announce(PersonSignedIn::class, fn (string $address): PersonSignedIn => new PersonSignedIn($person, $address));
    }

    public function onFailed(Failed $event): void
    {
        $reason = $event->user === null ? SignInFailed::UNKNOWN_PERSON : SignInFailed::WRONG_PASSWORD;

        $this->announce(SignInFailed::class, fn (string $address): SignInFailed => new SignInFailed($address, $reason));
    }

    public function onLockout(Lockout $event): void
    {
        $this->announce(SignInFailed::class, fn (string $address): SignInFailed => new SignInFailed($address, SignInFailed::THROTTLED));
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->announce(SignInFailed::class, fn (string $address): SignInFailed => new SignInFailed($address, SignInFailed::TWO_FACTOR));
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user === null) {
            return;
        }

        $person = (string) $event->user->getAuthIdentifier();

        $this->announce(PersonSignedOut::class, fn (string $address): PersonSignedOut => new PersonSignedOut($person));
    }

    /**
     * Tells the listeners once the answer is sent, whatever its status: a
     * failed sign-in answers an error. The address is read now, while the
     * request is the person's.
     *
     * @param  class-string<Notification>  $hook
     * @param  callable(string): Notification  $build
     */
    private function announce(string $hook, callable $build): void
    {
        $hooks = app(HookDispatcher::class);

        if (! $hooks->wants($hook)) {
            return;
        }

        $address = (string) (request()->ip() ?? '');

        defer(function () use ($hooks, $build, $address): void {
            try {
                $hooks->notify($build($address));
            } catch (Throwable $failure) {
                report($failure);
            }
        }, always: true);
    }
}
