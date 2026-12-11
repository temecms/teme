<?php

/**
 * Says when an address rebuild has stopped moving and the scheduler has not
 * yet queued its next part (issue 927). It reads only the cursor the rebuild
 * keeps in the cache, as every admin page asks every check.
 *
 * @package Teme
 * @since   1.24.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Addresses\Operations\ResumeStalledAddressRebuild;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;
use Illuminate\Support\Facades\Cache;

final readonly class AddressRebuildStalled implements StatusCheck
{
    /** Five minutes past the point the scheduler resumes it, so a rebuild it is about to resume stays quiet. */
    private const int SHOWN_AFTER = ResumeStalledAddressRebuild::STALLED_AFTER + 300;

    public function key(): string
    {
        return 'address-rebuild-stalled';
    }

    public function ability(): string
    {
        return 'settings.general.manage';
    }

    public function label(): string
    {
        return __('Addresses');
    }

    public function banner(): ?StatusBanner
    {
        $shown = (array) Cache::get(RecomputeAddresses::PROGRESS, []);
        $rebuild = $shown['rebuild'] ?? null;

        if (! is_string($rebuild) || ($shown['running'] ?? false) !== true) {
            return null;
        }

        $state = Cache::get(RecomputeAddresses::PROGRESS.'.'.$rebuild);

        if (! is_array($state) || ! isset($state['moved']) || now()->getTimestamp() - (int) $state['moved'] < self::SHOWN_AFTER) {
            return null;
        }

        $message = ResumeStalledAddressRebuild::willResume($rebuild, $state)
            ? __('Rebuilding addresses has stopped moving, so some addresses are still the old ones. The scheduler queues it again within a few minutes; if it does not, whoever runs the server should check that it is running.')
            : __('Rebuilding addresses has stopped, so some addresses are still the old ones. An administrator needs to start a new rebuild from Settings › Addresses.');

        return new StatusBanner('warning', $message, null, null, 10);
    }
}
