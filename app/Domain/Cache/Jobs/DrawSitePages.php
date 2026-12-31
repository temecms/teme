<?php

/**
 * Warm now, a batch at a time (issue 205): draws the pages it is given for
 * up to SECONDS, reports how far it got, and queues the rest; the last batch
 * ends the job. A page that can't be drawn is reported and passed by: its
 * next reader draws it. A cancelled job's next batch draws nothing.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Jobs;

use App\Domain\Cache\PageCache;
use App\Domain\Cache\PageWarmer;
use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Support\Security\JobActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Str;
use Throwable;

#[Connection('database-long')]
#[Queue('long')]
final class DrawSitePages implements ShouldQueue
{
    use Queueable;

    /** Seconds of real time one batch draws for, so other long work gets its turn. */
    private const int SECONDS = 45;

    /** Pages drawn between two reports, each of which also asks whether the job was cancelled. */
    private const int REPORT_EVERY = 25;

    public int $tries = 2;

    public int $maxExceptions = 1;

    public int $timeout = 300;

    /**
     * @param  list<string>  $urls  the addresses still to draw, in order
     */
    public function __construct(
        public readonly string $jobId,
        public readonly array $urls,
        public readonly JobActor $actor,
    ) {}

    public function handle(PageWarmer $warmer): void
    {
        $started = microtime(true);
        $rest = $this->urls;

        if (! $this->report(0)) {
            return;
        }

        while ($rest !== [] && microtime(true) - $started < self::SECONDS) {
            // Switched off meanwhile, nothing would be stored.
            if (! PageCache::enabled()) {
                $this->fails(__('The page cache was switched off.'));

                return;
            }

            $batch = array_slice($rest, 0, self::REPORT_EVERY);
            $rest = array_slice($rest, self::REPORT_EVERY);

            foreach ($batch as $url) {
                try {
                    $warmer->warm($url);
                } catch (Throwable $failure) {
                    report($failure);
                }
            }

            if (! $this->report(count($batch))) {
                return;
            }
        }

        if ($rest !== []) {
            self::dispatch($this->jobId, $rest, $this->actor);

            return;
        }

        $this->actor->bind();
        app(FinishJob::class)->execute(new FinishJobInput($this->jobId, __('The page cache is warm.'), $this->actor->userId));
    }

    /**
     * Ends the job as failed once the queue has given up on a batch.
     */
    public function failed(Throwable $exception): void
    {
        $this->fails(Str::limit($exception->getMessage(), 200));
    }

    /**
     * Says how many more pages were drawn, and answers whether to go on:
     * false for a job cancelled or ended. As the job's own actor, whom
     * drawing a page forgets (PageWarmer gives each a fresh scope).
     */
    private function report(int $drawn): bool
    {
        $this->actor->bind();

        return app(ReportJobProgress::class)->execute(new ReportJobProgressInput($this->jobId, advancedBy: $drawn, actorId: $this->actor->userId)) === true;
    }

    private function fails(string $why): void
    {
        $this->actor->bind();
        app(FailJob::class)->execute(new FailJobInput($this->jobId, $why, $this->actor->userId));
    }
}
