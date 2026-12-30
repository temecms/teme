<?php

/**
 * Says whether a production site's email is really sent (I-378): the log
 * and array mailers keep every password reset and alert to themselves.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Deployment\Health\Checks;

use App\Domain\Deployment\Health\DoctorCheck;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Mail\SiteEmail;

final readonly class Mailer implements DoctorCheck
{
    public function title(): string
    {
        return 'Email';
    }

    public function examine(): array
    {
        $mailer = (string) config('mail.default');

        // Set up in the admin, or not yet (issue 646).
        if (! SiteEmail::setByServer()) {
            $email = app(SiteEmail::class);

            return match (true) {
                $email->sends() => [new Finding(Severity::Ok, "Email goes through {$email->through()}, set up in Settings › Email.")],
                app()->isProduction() => [new Finding(Severity::Warning, 'Email isn’t set up, so password resets, invitations and backup alerts are never sent.', 'Set it up in Settings › Email, or with MAIL_MAILER and its settings.')],
                default => [new Finding(Severity::Ok, 'Email isn’t set up, so it goes to the log.')],
            };
        }

        if (app()->isProduction() && in_array($mailer, ['log', 'array'], true)) {
            return [new Finding(Severity::Warning, "MAIL_MAILER is {$mailer}, so password resets, invitations and backup alerts are never sent.", 'Set MAIL_MAILER and its settings for a real mail service.')];
        }

        return [new Finding(Severity::Ok, "Email goes through {$mailer}.")];
    }
}
