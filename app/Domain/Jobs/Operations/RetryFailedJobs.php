<?php

/**
 * Retries every failed job that can be retried, in the background (issue
 * 161): after commit it queues the first batch, and each batch queues the
 * next, so a press returns at once however many jobs failed. Each job is
 * still retried through RetryJob, authorized on its own. Only those who hold
 * jobs.manage may ask. Returns how many failed jobs it set out to retry.
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs\Operations;

use App\Domain\Jobs\JobAccess;
use App\Domain\Jobs\Jobs\RetryFailedJobsBatch;
use App\Domain\Jobs\Operations\Input\RetryFailedJobsInput;
use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class RetryFailedJobs extends BaseOperation
{
    public function __construct(private Actors $actors, private TrackedJobList $list) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var RetryFailedJobsInput $input */
        $actorId = $input->actorId();
        $allowed = $actorId === null ? Operator::isPresent() : $this->actors->find($actorId)?->can(JobAccess::MANAGE) === true;

        if (! $allowed) {
            throw new AuthorizationException('Only those who look after jobs retry every failed job.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): int
    {
        /** @var RetryFailedJobsInput $input */
        $count = $this->list->failedCount();

        if ($count === 0) {
            return 0;
        }

        $actorId = $input->actorId();

        // Rule 6: the batches start once this has committed.
        DB::afterCommit(fn () => RetryFailedJobsBatch::dispatch($actorId));

        return $count;
    }
}
