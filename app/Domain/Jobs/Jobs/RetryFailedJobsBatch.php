<?php

/**
 * One batch of "Retry all failed" (issue 161): retries up to 200 failed jobs
 * through RetryJob, each authorized on its own as the person who asked, then
 * queues the next batch after the last job it looked at. A job that can't be
 * retried stays failed and is passed over, so the batches always end.
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Jobs;

use App\Domain\Jobs\Operations\Input\RetryJobInput;
use App\Domain\Jobs\Operations\RetryJob;
use App\Domain\Jobs\Queries\TrackedJobList;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

final class RetryFailedJobsBatch implements ShouldQueue
{
    use Queueable;

    /** How many failed jobs one batch retries. */
    public const int SIZE = 200;

    public function __construct(public readonly ?string $actorId, public readonly ?string $after = null) {}

    public function handle(TrackedJobList $list, RetryJob $retry): void
    {
        $ids = $list->failedIds(self::SIZE, $this->after);

        foreach ($ids as $id) {
            try {
                $retry->execute(new RetryJobInput($id, $this->actorId));
            } catch (AuthorizationException|ValidationException|ModelNotFoundException) {
                // Left failed: someone may retry it on its own, with the reason shown there.
            }
        }

        if (count($ids) === self::SIZE) {
            self::dispatch($this->actorId, $ids[array_key_last($ids)]);
        }
    }
}
