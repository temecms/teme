<?php

/**
 * A plugin's Jobs door (I-3445): queues one of its declared jobs as a tracked
 * plugin-job, with a JSON-ready payload of at most 64 KB, after a delay or
 * once while one waits when asked (docs/plans/plugin-sockets-1.md).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Jobs;

use App\Domain\Jobs\JobCause;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Operations\Input\StartJobInput;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\ReadingWindow;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

final readonly class PluginJobs implements Jobs
{
    /** The largest payload a plugin may queue, in bytes. */
    public const int MOST_BYTES = 65_536;

    public function __construct(
        private string $name,
        private string $code,
        private StartJob $start,
        private PluginRegistry $registry,
        private ?JobActor $as = null,
        private bool $notifyOnFinish = false,
    ) {}

    public function queue(string $key, array $payload = [], ?string $label = null, ?QueueOptions $options = null): string
    {
        ReadingWindow::refuseWrites();

        $payload = $this->ready($payload);
        $declared = $this->declared($key);
        $actor = $this->actor();
        $notify = $this->shouldNotifyOnFinish();
        $label ??= $declared['label'];

        if ($options?->uniqueKey === null) {
            return $this->startRun($key, $payload, $label, $declared, $actor, null, $options->delaySeconds ?? 0, $notify);
        }

        $unique = $options->uniqueKey;

        // Once while one waits: the lock keeps two callers from both missing
        // the waiting run; the partial unique index is the backstop.
        return DB::transaction(function () use ($key, $payload, $label, $declared, $actor, $unique, $options, $notify): string {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["plugin-job:{$this->code}:{$key}:{$unique}"]);

            $waiting = DB::table('tracked_jobs')
                ->where('owner', $this->code)
                ->where('run_type', PluginJobKind::KEY)
                ->where('run_id', $key)
                ->where('unique_key', $unique)
                ->where('state', JobState::Waiting->value)
                ->value('id');

            if (is_string($waiting)) {
                return $waiting;
            }

            return $this->startRun($key, $payload, $label, $declared, $actor, $unique, $options->delaySeconds, $notify);
        });
    }

    /**
     * Why the run begins (issue 2009): a button or a menu's action a person
     * chose, a schedule, whatever the running job began for, or the plugin
     * itself, as when it hears that something was published.
     */
    private function cause(): JobCause
    {
        if ($this->as !== null) {
            return $this->notifyOnFinish ? JobCause::Asked : JobCause::Schedule;
        }

        $current = app(CurrentJobActor::class);

        return match (true) {
            $current->get() !== null => $current->cause(),
            app(PersonPressed::class)->on($this->code) => JobCause::Asked,
            default => JobCause::Plugin,
        };
    }

    /**
     * Records the run as waiting and dispatches it after commit, after the
     * delay when there is one.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{key: string, label: string, long: bool, tries: int, backoff: list<int>}  $declared
     */
    private function startRun(string $key, array $payload, string $label, array $declared, JobActor $actor, ?string $uniqueKey, int $delaySeconds, bool $notifyOnFinish): string
    {
        $id = $this->start->execute(new StartJobInput(
            kind: PluginJobKind::KEY,
            label: $label,
            runType: PluginJobKind::KEY,
            runId: $key,
            actorId: $actor->userId,
            owner: $this->code,
            payload: $payload,
            uniqueKey: $uniqueKey,
            cause: $this->cause(),
        ));

        $job = RunPluginJob::configure(
            new RunPluginJob($this->code, $key, $id, $actor, $notifyOnFinish),
            $declared,
        );

        DB::afterCommit(function () use ($job, $declared, $delaySeconds): void {
            $job->onConnection($declared['long'] ? 'database-long' : (string) config('queue.default'))
                ->onQueue($declared['long'] ? 'long' : 'default');

            if ($delaySeconds > 0) {
                $job->delay($delaySeconds);
            }

            dispatch($job);
        });

        return $id;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     *
     * @return array<string, mixed>
     */
    private function ready(array $payload): array
    {
        if ($payload !== [] && array_is_list($payload)) {
            throw new InvalidArgumentException('A job’s payload must be JSON-ready data.');
        }

        $this->assertReady($payload);

        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('A job’s payload must be JSON-ready data.');
        }

        if (strlen($json) > self::MOST_BYTES) {
            throw new InvalidArgumentException('A job’s payload may be at most 64 KB.');
        }

        /** @var array<string, mixed> */
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function assertReady(array $payload): void
    {
        foreach ($payload as $value) {
            if (is_object($value)) {
                throw new InvalidArgumentException('A job’s payload must be JSON-ready data.');
            }

            if (is_array($value)) {
                $this->assertReady($value);
            }
        }
    }

    /**
     * @return array{key: string, label: string, long: bool, tries: int, backoff: list<int>}
     */
    private function declared(string $key): array
    {
        $plugin = $this->registry->find($this->name);
        $manifest = $plugin instanceof FoundPlugin ? $plugin->manifest : null;

        if (! $manifest instanceof Manifest) {
            throw new InvalidArgumentException("The plugin {$this->name} has no manifest.");
        }

        $job = DeclaredJobs::of($manifest)->job($key);

        if ($job === null) {
            throw new InvalidArgumentException("The plugin doesn’t declare a job named {$key}.");
        }

        return $job;
    }

    private function actor(): JobActor
    {
        if ($this->as !== null) {
            return $this->as;
        }

        $current = app(CurrentJobActor::class)->get();

        if ($current !== null) {
            return $current;
        }

        $id = Auth::id();

        if ($id !== null) {
            return JobActor::person($id);
        }

        // Scheduled publications go live as the operator, but the job is the administrator's (issue 1916).
        if (Operator::isPresent() && ! app(ScheduledPass::class)->isRunning()) {
            return JobActor::operator();
        }

        $record = PluginRecord::query()->where('code', $this->code)->first();

        if ($record?->consented_by !== null && app(ScheduleRunner::class)->mayManage((string) $record->consented_by)) {
            return JobActor::person((string) $record->consented_by);
        }

        // With no such administrator left, the pass still queues it, as the operator.
        if (Operator::isPresent()) {
            return JobActor::operator();
        }

        throw new InvalidArgumentException('Only a person or the operator queues a plugin job.');
    }

    /**
     * Whether this queue should tell the person's inbox when the run finishes:
     * an explicit person action (constructor flag), or a nested queue from such
     * a run. Schedules, hooks (including a bare Auth::id() during a signed-in
     * save), the enabling-administrator fallback, and the operator stay quiet.
     */
    private function shouldNotifyOnFinish(): bool
    {
        if ($this->as !== null) {
            return $this->notifyOnFinish;
        }

        $current = app(CurrentJobActor::class);

        return $current->get() !== null && $current->notifyOnFinish();
    }
}
