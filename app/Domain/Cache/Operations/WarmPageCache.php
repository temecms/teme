<?php

/**
 * Warms the page cache by hand, for whoever holds page-cache.clear (issue
 * 205): the pages teme:cache:warm draws, on the queue, as a job Tools › Jobs
 * shows and can stop. Refused while the page cache is off, while the site is
 * in maintenance mode, when no page would be stored, and while an earlier
 * one still runs.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Operations;

use App\Domain\Cache\Jobs\DrawSitePages;
use App\Domain\Cache\Operations\Input\WarmPageCacheInput;
use App\Domain\Cache\PageCache;
use App\Domain\Cache\PageWarmingJobKind;
use App\Domain\Cache\WarmAddresses;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\Input\StartJobInput;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class WarmPageCache extends BaseOperation
{
    public function __construct(
        private readonly Actors $actors,
        private readonly StartJob $startJob,
        private readonly WarmAddresses $addresses,
    ) {}

    /**
     * The job warming the page cache now, or null when none is.
     */
    public static function running(): ?TrackedJob
    {
        return TrackedJob::query()
            ->where('kind', PageWarmingJobKind::KEY)
            ->whereIn('state', [JobState::Waiting->value, JobState::Running->value])
            ->first();
    }

    protected function authorize(OperationInput $input): void
    {
        if ($this->actors->find($input->actorId())?->can('page-cache.clear') !== true) {
            throw new AuthorizationException('Not permitted to warm the page cache.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        $problem = match (true) {
            ! PageCache::enabled() => __('The page cache is off, so there’s nothing to warm.'),
            app()->isDownForMaintenance() => __('The site is in maintenance mode, so its pages can’t be drawn now.'),
            self::running() !== null => __('The page cache is being warmed already.'),
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['warm' => [$problem]]);
        }
    }

    /**
     * @return int how many pages it draws
     */
    protected function perform(OperationInput $input): int
    {
        /** @var WarmPageCacheInput $input */
        $urls = $this->addresses->first();
        $actorId = $input->actorId();
        $jobId = (string) $this->startJob->execute(new StartJobInput(
            kind: PageWarmingJobKind::KEY,
            label: __('Warm the page cache'),
            total: count($urls),
            actorId: $actorId,
        ));

        // Rule 6: queued only once the job is there to report on.
        DB::afterCommit(fn () => DrawSitePages::dispatch($jobId, $urls, JobActor::of($actorId)));

        return count($urls);
    }
}
