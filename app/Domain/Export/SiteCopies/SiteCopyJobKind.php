<?php

/**
 * The copy of the site as Tools › Jobs follows it: trying again makes it
 * from the start, as whoever asked for it.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export\SiteCopies;

use App\Domain\Jobs\JobKind;
use App\Domain\Jobs\JobRecord;

final readonly class SiteCopyJobKind implements JobKind
{
    public const string KEY = 'site-copy';

    public function key(): string
    {
        return self::KEY;
    }

    public function retry(JobRecord $job, ?string $actorId): void
    {
        // Whoever asked receives it; an account since removed has no inbox, and the work then ends by itself.
        if ($job->startedBy !== null) {
            MakeSiteCopy::dispatch($job->id, (string) $job->startedBy);
        }
    }

    public function cancel(JobRecord $job, ?string $actorId): void
    {
        // The work looks before each of its steps, and stops.
    }
}
