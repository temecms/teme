<?php

/**
 * Warm now as a kind of tracked job (issue 205): retrying carries on after
 * the pages already drawn, as whoever retries; cancelling leaves nothing to
 * drop, since the next batch's first report stops it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache;

use App\Domain\Cache\Jobs\DrawSitePages;
use App\Domain\Jobs\JobKind;
use App\Domain\Jobs\JobRecord;
use App\Domain\Support\Security\JobActor;

final readonly class PageWarmingJobKind implements JobKind
{
    /** The kind's key. */
    public const string KEY = 'page-cache.warm';

    public function __construct(private WarmAddresses $addresses) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function retry(JobRecord $job, ?string $actorId): void
    {
        DrawSitePages::dispatch($job->id, array_slice($this->addresses->first(), $job->done), JobActor::of($actorId));
    }

    public function cancel(JobRecord $job, ?string $actorId): void
    {
        // Nothing is queued apart from the next batch, whose first report answers false for a cancelled job.
    }
}
