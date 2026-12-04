<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Tests\Fixtures\Deployment\DeployRun;
use Throwable;

/**
 * An update in the middle of long-running work (issue 796), as a test runs
 * it on the database queue in this process: workers take jobs one at a time,
 * with the tries a site's workers give, and the update meets the work in one
 * of three ways. It comes between two jobs; it cuts a job off right after its
 * first commit, so what committed stays, nothing after it runs, and the job
 * is taken again once the queue's retry window passes; or it stops a worker
 * after its job finished and before the queue let go of it, so the job is
 * handed out again. The update itself runs a release's migration and tells
 * the workers to restart, as teme:deploy does.
 */
final class UpdateDrill
{
    /** The tries a site's workers give a job that names none, as docker/teme's worker commands do. */
    public const int TRIES = 3;

    /** The ways an update meets the work. */
    public const string BETWEEN = 'between two jobs';

    public const string CUT_OFF = 'cutting a job off part way';

    public const string HANDED_OUT_AGAIN = 'after a job committed, before the queue let it go';

    /** @var list<string> the jobs the update met, by class, for a test that names them */
    public array $met = [];

    /** Whether a cut-off job had committed something before it was cut. */
    public bool $committedBeforeCut = false;

    /**
     * Puts this test's work on the database queue, the long queue included, as a site runs it.
     */
    public static function onTheQueue(): self
    {
        config(['queue.default' => 'database', 'queue.connections.database-long.driver' => 'database']);

        return new self;
    }

    /**
     * Every way an update meets the work, for a dataset.
     *
     * @return array<string, array{string}>
     */
    public static function ways(): array
    {
        return [
            self::BETWEEN => [self::BETWEEN],
            self::CUT_OFF => [self::CUT_OFF],
            self::HANDED_OUT_AGAIN => [self::HANDED_OUT_AGAIN],
        ];
    }

    /**
     * Works $jobs jobs, then the update meets the next one the way named, then the workers on the new release work
     * the queue until it is empty. Returns false when the queue was empty before the update met a job.
     */
    public function run(string $way, int $jobs = 0): bool
    {
        $this->work($jobs);

        $met = match ($way) {
            self::BETWEEN => $this->pending() > 0,
            self::CUT_OFF => $this->cutOff(),
            self::HANDED_OUT_AGAIN => $this->handOutAgain(),
            default => throw new LogicException("No way of meeting work is called {$way}."),
        };

        $this->update();
        $this->work();

        return $met;
    }

    /**
     * The update: the release's migration, then the workers told to restart.
     */
    public function update(): void
    {
        app('migrator')->path(DeployRun::migrations('probe'));
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('queue:restart');
    }

    /**
     * Works the queue as a worker does, a job at a time, the long queue first: $max jobs, or until none is due.
     */
    public function work(int $max = 2000): void
    {
        for ($ran = 0; $ran < $max && $this->pending() > 0; $ran++) {
            Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'long,default', '--once' => true, '--sleep' => 0, '--tries' => self::TRIES]);
        }
    }

    /**
     * How many jobs a worker would take now: due and not taken, or taken longer ago than the retry window.
     */
    public function pending(): int
    {
        $now = now()->getTimestamp();

        return DB::table('jobs')
            ->where(fn ($query) => $query
                ->where(fn ($free) => $free->whereNull('reserved_at')->where('available_at', '<=', $now))
                ->orWhere('reserved_at', '<=', $now - $this->retryAfter()))
            ->count();
    }

    /**
     * The update cuts the next job off part way, as a container's end does: right after the job's first commit, or
     * before the queue lets go of it if it never commits one. What committed stays; nothing after it runs. The job
     * stays taken until the retry window passes.
     */
    private function cutOff(): bool
    {
        $job = $this->take();

        if ($job === null) {
            return false;
        }

        $connection = DB::connection();
        $base = $connection->transactionLevel();
        $state = (object) ['active' => true, 'cut' => false];

        // Once cut, no statement reaches the database: the process has ended.
        $connection->beforeExecuting(function (string $query) use ($state): void {
            if (! $state->active) {
                return;
            }

            if (! $state->cut && preg_match('/^delete from "jobs"/i', $query) === 1) {
                $state->cut = true;
            }

            if ($state->cut) {
                throw new CutOff;
            }
        });

        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($state, $base): void {
            if ($state->active && ! $state->cut && $event->connection->transactionLevel() === $base) {
                $state->cut = true;
                $this->committedBeforeCut = true;

                throw new CutOff;
            }
        });

        try {
            $job->fire();
        } catch (Throwable) {
            // Cut off: nothing it threw reached a worker.
        } finally {
            $state->active = false;

            if ($connection->transactionLevel() > $base) {
                $connection->rollBack($base);
            }
        }

        // The retry window passes while the new release starts.
        DB::table('jobs')->where('id', $job->getJobId())->update(['reserved_at' => now()->getTimestamp() - $this->retryAfter() - 1]);

        return true;
    }

    /**
     * The update stops the worker once the next job has committed and before the queue let go of it: the job's
     * row comes back, taken, and the queue hands it out again once the retry window passes.
     */
    private function handOutAgain(): bool
    {
        $job = $this->take();

        if ($job === null) {
            return false;
        }

        $row = (array) DB::table('jobs')->where('id', $job->getJobId())->first();
        app('queue.worker')->process('database', $job, new WorkerOptions(sleep: 0, maxTries: self::TRIES));

        if (! DB::table('jobs')->where('id', $row['id'])->exists()) {
            DB::table('jobs')->insert([...$row, 'reserved_at' => now()->getTimestamp() - $this->retryAfter() - 1]);
        }

        return true;
    }

    /**
     * Takes the next job as a worker does, long queue first, and notes its class.
     */
    private function take(): ?DatabaseJob
    {
        /** @var DatabaseQueue $queue */
        $queue = Queue::connection('database');

        foreach (['long', 'default'] as $name) {
            $job = $queue->pop($name);

            if ($job instanceof DatabaseJob) {
                $this->met[] = $job->resolveName();

                return $job;
            }
        }

        return null;
    }

    private function retryAfter(): int
    {
        return (int) config('queue.connections.database.retry_after', 90);
    }
}
