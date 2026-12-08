<?php

/**
 * Sends a notice now from a queued job, once for each person, however many times the queue hands that job out
 * (issue 910): an update that cuts a job off, or stops it before the queue let it go, has it taken up again, and
 * whoever it already sent to is left out. A person is marked before the send, so a send cut off part way is lost
 * rather than repeated.
 *
 * @package Teme
 * @since   1.15.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Notices;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Notifications\Notification;
use Throwable;

final readonly class SendOnce
{
    /** Far longer than any queue's retry window, so a job handed out again still finds its marks. */
    public const int HOURS = 24;

    public function __construct(private Repository $cache) {}

    /**
     * Sends $notice to $person now, unless this job already did on an earlier run, or, given a $key, unless that key was already sent to them. With no job and no key, it sends.
     */
    public function to(?Job $job, User $person, Notification $notice, ?string $key = null): void
    {
        // A key stands for one thing sent once however often it is asked for, such as a release's notice.
        $run = $key ?? $job?->uuid();

        $mark = 'teme.notice-sent.'.$run.'.'.$person->getKey();

        if ($run !== null && ! $this->cache->add($mark, true, now()->addHours(self::HOURS))) {
            return;
        }

        try {
            $person->notifyNow($notice);
        } catch (Throwable $failure) {
            // Not sent: a retry of the job, queue:retry's included, sends it.
            if ($run !== null) {
                $this->cache->forget($mark);
            }

            throw $failure;
        }
    }
}
