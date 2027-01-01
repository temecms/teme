<?php

/**
 * Tells administrators that a live site can't send email (issue 646): no
 * password reset, invitation or backup warning reaches anyone. A site under
 * development says nothing, and neither does a copy, which holds its email.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Mail\SiteEmail;
use App\Domain\Site\SiteCopy;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;

final readonly class EmailSetUp implements StatusCheck
{
    public function __construct(private SiteEmail $email) {}

    public function key(): string
    {
        return 'email';
    }

    public function ability(): string
    {
        return SiteEmail::ABILITY;
    }

    public function label(): string
    {
        return __('Email');
    }

    public function banner(): ?StatusBanner
    {
        return ! app()->isProduction() || SiteCopy::holdsOutbound() || $this->email->sends()
            ? null
            : new StatusBanner('error', __('This site can’t send email, so password resets, invitations and backup warnings reach nobody.'), 'Set up email', route('settings.email'), 85);
    }
}
