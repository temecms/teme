<?php

/**
 * Core's one runner for a plugin's declared job (I-3445): builds the plugin
 * with its doors, runs the handler, tracks progress, and records success or
 * failure. Carries only scalars plus the actor.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Jobs;

use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginHttp;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\SafeMode;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobStopped;
use Teme\Contracts\Jobs\PluginHasJobs;
use Throwable;

final class RunPluginJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Set by configure() for a job declared with one try. */
    public ?int $maxExceptions = null;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    /** Fits the default queue's retry window (tests/Architecture/QueueWindowsTest.php); long jobs raise this in configure(). */
    public int $timeout = 75;

    public function __construct(
        public readonly string $pluginCode,
        public readonly string $jobKey,
        public readonly string $trackedJobId,
        public readonly JobActor $actor,
        public readonly bool $notifyOnFinish = false,
    ) {}

    /**
     * @param  array{key: string, label: string, long: bool, tries: int, backoff: list<int>}  $declared
     */
    public static function configure(self $job, array $declared): self
    {
        // One try declared: an update's cut-off doesn't spend it, and a real failure still ends it (issue 910).
        $job->tries = $declared['tries'] === 1 ? 2 : $declared['tries'];
        $job->maxExceptions = $declared['tries'] === 1 ? 1 : null;
        $job->backoff = $declared['backoff'];
        $job->timeout = $declared['long'] ? 1800 : 75;

        return $job;
    }

    public function handle(
        PluginRegistry $registry,
        PluginLoader $loader,
        SafeMode $safeMode,
        CancelJob $cancel,
        FailJob $fail,
        FinishJob $finish,
        ReportJobProgress $report,
    ): void {
        $this->actor->bind();

        $current = app(CurrentJobActor::class);
        $current->set($this->actor, $this->notifyOnFinish);

        try {
            $this->run($registry, $loader, $safeMode, $cancel, $fail, $finish, $report);
        } finally {
            $current->clear();
        }
    }

    /**
     * Runs the plugin's handler while the write doors know who queued the job.
     */
    private function run(
        PluginRegistry $registry,
        PluginLoader $loader,
        SafeMode $safeMode,
        CancelJob $cancel,
        FailJob $fail,
        FinishJob $finish,
        ReportJobProgress $report,
    ): void {
        $tracked = TrackedJob::query()->find($this->trackedJobId);

        if ($tracked === null || $tracked->state->ended()) {
            return;
        }

        $record = PluginRecord::query()->where('code', $this->pluginCode)->first();
        $plugin = $record === null ? null : $registry->find($record->name);
        $manifest = $plugin?->manifest;
        $granted = in_array('jobs', $record->consent['capabilities'] ?? [], true);

        // Background enabler path: cancel when that administrator lost manage,
        // or their account was deleted (nullOnDelete clears consented_by and
        // started_by while the queued actor still holds the old id). A quiet
        // Auth::id() queue from another signed-in person must still run.
        $enablerGone = ! $this->notifyOnFinish
            && $record !== null
            && ! $this->actor->isOperator()
            && (
                (
                    $record->consented_by !== null
                    && (string) $record->consented_by === (string) $this->actor->userId
                    && ! app(ScheduleRunner::class)->mayManage((string) $record->consented_by)
                )
                || (
                    $record->consented_by === null
                    && $tracked->started_by === null
                    && ! app(ScheduleRunner::class)->mayManage((string) $this->actor->userId)
                )
            );

        if ($record === null
            || $record->state !== PluginRecord::ENABLED
            || $plugin === null
            || $manifest === null
            || ! $granted
            || ! Consent::covers($record->consent, $manifest)
            || $safeMode->active()
            || $enablerGone) {
            $this->cancelQuietly($cancel);

            return;
        }

        $declared = DeclaredJobs::of($manifest)->job($this->jobKey) ?? [
            'key' => $this->jobKey,
            'label' => $this->jobKey,
            'long' => false,
            'tries' => 1,
            'backoff' => [1],
        ];
        self::configure($this, $declared);

        $instance = $loader->instance($plugin, $record, httpSeconds: $declared['long'] ? 300 : null, answerBytes: $declared['long'] ? PluginHttp::LONG_ANSWER_BYTES : null);
        $handler = $instance instanceof PluginHasJobs ? ($instance->jobs()[$this->jobKey] ?? null) : null;

        if ($handler === null) {
            $this->tries = 1;
            $fail->execute(new FailJobInput(
                $this->trackedJobId,
                __('The plugin has no handler for :key', ['key' => $this->jobKey]),
                $this->actor->userId,
            ));

            return;
        }

        $context = new PluginJobContext(
            $this->trackedJobId,
            $tracked->payload,
            max(1, $this->attempts()),
            $record->name,
            $record->code,
            $this->actor,
            $report,
        );

        // Running before the handler reads anything: work queued under the same unique key from now on
        // is a new run, not a repeat of this one (issue 1775). False when it was cancelled a moment ago.
        if (! $report->execute(new ReportJobProgressInput($this->trackedJobId, actorId: $this->actor->userId))) {
            return;
        }

        try {
            $handler->handle($context);
        } catch (NoPersonToActFor $nobody) {
            // Another try would ask for the same person, so it fails now.
            $this->tries = 1;
            $fail->execute(new FailJobInput($this->trackedJobId, $nobody->getMessage(), $this->actor->userId));

            return;
        } catch (JobFailed $failed) {
            // The handler said this failure isn't worth another try.
            $this->tries = 1;
            $fail->execute(new FailJobInput(
                $this->trackedJobId,
                self::failureMessage($failed->getMessage()),
                $this->actor->userId,
                permanent: true,
            ));

            return;
        } catch (JobStopped) {
            return;
        } catch (Throwable $failure) {
            report($failure);

            throw $failure;
        }

        // Background runs stay quiet on success; a person-started run tells their inbox.
        $finish->execute(new FinishJobInput(
            $this->trackedJobId,
            $context->closingMessage(),
            $this->actor->userId,
            notify: $this->notifyOnFinish,
        ));
    }

    public function failed(?Throwable $exception): void
    {
        $this->actor->bind();

        app(FailJob::class)->execute(new FailJobInput(
            $this->trackedJobId,
            $exception === null ? __('It failed.') : self::failureMessage($exception->getMessage()),
            $this->actor->userId,
        ));
    }

    /**
     * Ends the run as cancelled without an inbox line. Falls back to the
     * operator when the queued person can no longer authorise (a deleted
     * account nulls started_by), as DisablePlugin does for waiting jobs.
     */
    private function cancelQuietly(CancelJob $cancel): void
    {
        try {
            $cancel->execute(new CancelJobInput($this->trackedJobId, $this->actor->userId));
        } catch (AuthorizationException) {
            $previous = app(Elevation::class);
            app()->instance(Elevation::class, new OperatorElevation);

            try {
                $cancel->execute(new CancelJobInput($this->trackedJobId, null));
            } catch (ValidationException) {
                // DisablePlugin or another cancel may have ended it after we loaded the row.
            } finally {
                app()->instance(Elevation::class, $previous);
            }
        } catch (ValidationException) {
            // DisablePlugin or another cancel may have ended it after we loaded the row.
        }
    }

    /**
     * The first line of a failure, cut at 200 characters, or "It failed." when blank.
     */
    private static function failureMessage(string $message): string
    {
        $line = self::firstLine($message);

        return $line === '' ? __('It failed.') : $line;
    }

    private static function firstLine(string $message): string
    {
        $line = strtok(str_replace("\r\n", "\n", $message), "\n");
        $line = is_string($line) ? trim($line) : trim($message);

        return mb_substr($line, 0, 200);
    }
}
