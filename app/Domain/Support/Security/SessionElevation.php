<?php

/**
 * A password confirmation within security.elevation_minutes, by the person the
 * Operation acts for. Fortify records the confirmation time.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support\Security;

use Illuminate\Http\Request;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\SettingsReader;

final class SessionElevation implements Elevation
{
    public function __construct(
        private readonly Request $request,
        private readonly SettingsReader $settings,
    ) {}

    public function ensure(OperationInput $input, bool $recent = false): void
    {
        $userId = $this->request->user()?->getAuthIdentifier();

        $isSamePerson = $userId !== null && $input->actorId() === (string) $userId;
        $isFresh = $this->request->hasSession() && new PasswordConfirmation($this->settings)->counts($this->request->session(), $recent);

        if (! $isSamePerson || ! $isFresh) {
            throw new ElevationRequiredException;
        }
    }

    public function isOperator(): bool
    {
        return false;
    }
}
