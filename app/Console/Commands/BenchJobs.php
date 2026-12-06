<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Benchmark\NoopJob;
use Illuminate\Console\Command;

/**
 * Benchmark branch only: pushes small jobs, then drains them with one worker, timing both.
 */
final class BenchJobs extends Command
{
    /** @var string */
    protected $signature = 'teme:bench:jobs {count=2000}';

    /** @var string */
    protected $description = 'Benchmark branch only: time pushing and draining small jobs';

    public function handle(): int
    {
        $count = (int) $this->argument('count');
        $start = microtime(true);
        for ($i = 0; $i < $count; $i++) {
            NoopJob::dispatch($i)->onQueue('bench');
        }
        $pushed = microtime(true) - $start;

        $start = microtime(true);
        $this->callSilently('queue:work', ['--queue' => 'bench', '--stop-when-empty' => true, '--sleep' => 0]);
        $drained = microtime(true) - $start;

        $this->line(json_encode(['connection' => config('queue.default'), 'jobs' => $count, 'push_s' => round($pushed, 2), 'drain_s' => round($drained, 2), 'drain_jobs_per_s' => round($count / max($drained, 0.001), 1)]));

        return self::SUCCESS;
    }
}
