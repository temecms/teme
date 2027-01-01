<?php

/**
 * Tells administrators when readers keep asking for an address this site
 * refuses, because it isn't APP_URL's (issue 1748).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Deployment\Health\RefusedHosts;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;

final readonly class SiteAddressAnswers implements StatusCheck
{
    public function __construct(private RefusedHosts $refused) {}

    public function key(): string
    {
        return 'site-address-answers';
    }

    public function ability(): string
    {
        return 'settings.general.manage';
    }

    public function label(): string
    {
        return __('Site address');
    }

    public function banner(): ?StatusBanner
    {
        $asked = $this->refused->often();

        return $asked === null
            ? null
            : new StatusBanner('warning', __('Visitors are asking for :asked, and this site answers only to :own.', ['asked' => $asked, 'own' => (string) parse_url((string) config('app.url'), PHP_URL_HOST)]), null, null, 66);
    }
}
