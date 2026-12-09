<?php

/**
 * Tells administrators when a proxy hides visitors' addresses: a request
 * came with a forwarded address from a proxy Teme doesn't trust, so every
 * reader looks like the proxy (issue 994).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Deployment\Health\HiddenVisitorAddresses;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;

final readonly class VisitorAddressesHidden implements StatusCheck
{
    public function __construct(private HiddenVisitorAddresses $hidden) {}

    public function key(): string
    {
        return 'visitor-addresses-hidden';
    }

    public function ability(): string
    {
        return 'settings.general.manage';
    }

    public function label(): string
    {
        return __('Visitors’ addresses');
    }

    public function banner(): ?StatusBanner
    {
        return $this->hidden->seen()
            ? new StatusBanner('warning', HiddenVisitorAddresses::message(), null, null, 65)
            : null;
    }
}
