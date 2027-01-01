<?php

/**
 * teme:jobs:prune — deletes jobs that ended more than 90 days ago, a chunk
 * at a time, and all but the last few of a schedule's runs that went well
 * (issue 2009), through PruneJobs as the operator (I-104). Runs daily.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Jobs\Operations\Input\PruneJobsInput;
use App\Domain\Jobs\Operations\PruneJobs;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class PruneEndedJobs extends Command
{
    /** @var string */
    protected $signature = 'teme:jobs:prune {--chunk=1000 : Jobs per chunk}';

    /** @var string */
    protected $description = 'Delete jobs that ended more than 90 days ago';

    public function handle(PruneJobs $prune): int
    {
        // The operator, as teme:trash:purge is (operations.md, The operator).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $endedBefore = now()->subDays(90)->toImmutable();
        $chunk = max(1, min(10_000, (int) $this->option('chunk')));
        $deleted = 0;

        // The old ones, then a schedule's runs past the last few that went well (issue 2009).
        foreach ([false, true] as $scheduled) {
            // A chunk that deleted fewer than it could found no more rows to delete.
            do {
                $done = $prune->execute(new PruneJobsInput($endedBefore, $chunk, scheduled: $scheduled));
                $deleted += $done;
            } while ($done === $chunk);
        }

        $this->info(trans_choice('Deleted :count ended job.|Deleted :count ended jobs.', $deleted));

        return self::SUCCESS;
    }
}
