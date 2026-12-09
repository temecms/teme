<?php

/**
 * Marks the browser as signed in at every sign-in, a remembered one too,
 * so the page cache steps aside for it (I-262), with a value the site signs
 * so the request gate can trust it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth\Listeners;

use App\Domain\Cache\SignedInMarker;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use Teme\Contracts\Settings\SettingsReader;

final class SetSignedInMarker
{
    public function __construct(private readonly SettingsReader $settings) {}

    /**
     * The marker ends when the session's longest life does: the absolute
     * limit, or the remembered sign-in's days when this one is remembered.
     */
    public function handle(Login $event): void
    {
        $seconds = $this->settings->int('security', 'session_absolute_hours') * 3600;

        if ($event->remember) {
            $seconds = max($seconds, $this->settings->int('security', 'session_remember_days') * 86_400);
        }

        Cookie::queue(SignedInMarker::cookie($event->user->getAuthIdentifier(), min($seconds, SignedInMarker::LONGEST_SECONDS), request()->getHost()));
    }
}
