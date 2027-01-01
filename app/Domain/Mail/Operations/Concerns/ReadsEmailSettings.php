<?php

/**
 * What saving and trying the site's email share (issue 646): who may, what
 * must be filled in, and the kept password, which is only ever given to the
 * server it was typed for.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail\Operations\Concerns;

use App\Domain\Mail\EmailCheck;
use App\Domain\Mail\Operations\Input\EmailSettingsInput;
use App\Domain\Mail\SiteEmail;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsReader;

trait ReadsEmailSettings
{
    private function person(EmailSettingsInput $input): User
    {
        $person = $input->actorId === null ? null : User::query()->find($input->actorId);

        if ($person === null || ! $person->can(SiteEmail::ABILITY)) {
            throw new AuthorizationException('Not permitted to change how the site sends email.');
        }

        return $person;
    }

    /**
     * @return array<string, string>
     */
    private function missing(EmailSettingsInput $input): array
    {
        $problems = app(EmailCheck::class)->problems($input->values);

        if ($input->value('service') !== '' && $this->password($input) === null) {
            $problems['secrets.password'] = $this->kept() === null ? __('Fill this in.') : __('The mail server changed, so type its password too.');
        }

        return $problems;
    }

    /** The password to sign in with: the one typed, else the one kept, for the same server alone. */
    private function password(EmailSettingsInput $input): ?string
    {
        if ($input->password !== null && $input->password !== '') {
            return $input->password;
        }

        return strcasecmp($input->value('host'), app(SettingsReader::class)->string(SiteEmail::GROUP, 'host')) === 0 ? $this->kept() : null;
    }

    private function kept(): ?string
    {
        $kept = app(SecretReader::class)->secret(SiteEmail::GROUP, 'password');

        return $kept === '' ? null : $kept;
    }
}
