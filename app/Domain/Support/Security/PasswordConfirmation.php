<?php

/**
 * When the person last typed their password in this session, to sign in or
 * to confirm it, and whether that still counts (issue 1813): for
 * security.elevation_minutes, or for a short time for the few things that
 * ask again sooner.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support\Security;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;
use Teme\Contracts\Settings\SettingsReader;

final readonly class PasswordConfirmation
{
    /** The session's key, Laravel's own, which Fortify's confirmation writes. */
    public const string KEY = 'auth.password_confirmed_at';

    /** How long it counts for the few things that ask again sooner. */
    public const int RECENT_MINUTES = 15;

    public function __construct(private SettingsReader $settings) {}

    /** Notes that the password was typed now. */
    public static function note(Session $session): void
    {
        $session->put(self::KEY, Date::now()->getTimestamp());
    }

    /** When it was last typed, in seconds since 1970; 0 for never. */
    public static function at(Session $session): int
    {
        return (int) $session->get(self::KEY, 0);
    }

    /** How long it counts, in seconds. */
    public function lasts(bool $recent = false): int
    {
        $minutes = $this->settings->int('security', 'elevation_minutes');

        return ($recent ? min($minutes, self::RECENT_MINUTES) : $minutes) * 60;
    }

    /** Whether the last one still counts. */
    public function counts(Session $session, bool $recent = false): bool
    {
        $at = self::at($session);

        return $at > 0 && Date::now()->getTimestamp() - $at <= $this->lasts($recent);
    }
}
