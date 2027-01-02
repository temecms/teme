<?php

/**
 * Carries out the open update one pass at a time (I-3326): each pass reads the request's row, moves one step at most
 * one state, and records it, so a restarted updater carries on from the row. It starts a release through the host's
 * driver, watches the deployment it began and, where the driver can say, each part, proves the new version answers,
 * and switches back by starting the old version when the new release isn't healthy.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Updater;

use App\Domain\Deployment\DeployLock;
use App\Domain\Updates\GitHubReleases;
use App\Domain\Updates\Operations\BeginTemeUpdate;
use App\Domain\Updates\Operations\EndTemeUpdate;
use App\Domain\Updates\Operations\Input\BeginTemeUpdateInput;
use App\Domain\Updates\Operations\Input\EndTemeUpdateInput;
use App\Domain\Updates\Operations\Input\RecordTemeUpdateStepInput;
use App\Domain\Updates\Operations\RecordTemeUpdateStep;
use App\Domain\Updates\Queries\SiteQuiet;
use App\Domain\Updates\Queries\TemeUpdates;
use App\Domain\Updates\Release;
use App\Domain\Updates\ReleaseCheck;
use App\Domain\Updates\Requests\TemeUpdate;
use App\Domain\Updates\Requests\UpdateStatus;
use App\Domain\Updates\Requests\UpdateStep;
use App\Domain\Updates\TemeVersion;
use App\Domain\Updates\UpdatePlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Updates\CancelledByAPerson;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\GuardsUpdate;
use Teme\Contracts\Updates\HasPartHealth;
use Teme\Contracts\Updates\HasUpdaterOfItsOwn;
use Teme\Contracts\Updates\PartHealth;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\Contracts\Updates\UpdaterPlatform;

final readonly class UpdateRunner
{
    public const int PROBES = 3;

    /** Seconds a step waits for the platform to list a deployment before asking again. */
    public const int LIST_GRACE_SECONDS = 30;

    /** Seconds the deploy step must be old before the new release answering stands in for its missing record. */
    public const int DEPLOY_PROOF_AFTER = 300;

    /** Seconds it waits for a backup or an export, which can't be taken up again from where a deploy cuts it off. */
    public const int LONG_WAIT_SECONDS = 3600;

    /** Why an update ended when a person stopped its deployment at the host before anything moved (issue 2118). */
    public const string STOPPED = 'Stopped at the host. Nothing was changed.';

    /** What the deploy step says when it asked without waiting any longer. */
    private const string ASKED_ANYWAY = 'Asked while a backup or a job was still running; the site may be down longer.';

    public function __construct(
        private TemeUpdates $updates,
        private UpdaterPlatform $platform,
        private VersionProbe $probe,
        private GitHubReleases $github,
        private UpdatePlan $plan,
        private BeginTemeUpdate $begin,
        private RecordTemeUpdateStep $record,
        private EndTemeUpdate $end,
        private SiteQuiet $quiet,
        private DeployLock $lock,
        private QueueHold $queues,
    ) {}

    /**
     * Takes one pass over the open request, if there is one.
     */
    public function tick(): void
    {
        $update = $this->updates->open();

        if ($update === null) {
            return;
        }

        try {
            match (true) {
                $update->status === UpdateStatus::Requested => $this->beginOrRefuse($update),
                $update->switchingBack() => $this->switchBack($update),
                default => $this->advance($update),
            };
        } catch (PlatformUnreadable $unreadable) {
            $this->unreadable($update->id, $unreadable->getMessage());
        } catch (PlatformRefused $refused) {
            $this->refused($update->id, $refused->getMessage());
        }
    }

    /**
     * Whether an update is under way, which is how often the updater looks.
     */
    public function running(): bool
    {
        return $this->updates->open()?->status === UpdateStatus::Running;
    }

    private function beginOrRefuse(TemeUpdate $update): void
    {
        if (TemeVersion::current() !== $update->from) {
            $this->refuse($update, $this->staleSentence($update) ?? 'This site runs Teme '.TemeVersion::current()." now, not {$update->from}. Request the update again.");

            return;
        }

        $refusal = $this->plan->refusal($update->kind, $update->to, ignoring: $update->id);

        if ($refusal !== null) {
            $this->refuse($update, $refusal);

            return;
        }

        $fresh = $this->github->ask(null);

        if ($fresh->outcome !== ReleaseCheck::FOUND) {
            $this->refuse($update, 'Teme couldn’t read the release list from GitHub just now, so nothing was changed: '.(string) $fresh->error);

            return;
        }

        $listed = array_filter($fresh->releases, fn (Release $release): bool => $release->version === $update->to);

        if ($listed === []) {
            $this->refuse($update, "GitHub no longer lists Teme {$update->to}, so nothing was changed.");

            return;
        }

        [$older, $newer] = TemeVersion::compare($update->from, $update->to) < 0 ? [$update->from, $update->to] : [$update->to, $update->from];
        $marked = UpdatePlan::marksBetween($older, $newer, $fresh->releases);

        if ($marked !== null) {
            $this->refuse($update, $marked);

            return;
        }

        // What only this host knows to check before anything changes, in the driver's own words.
        $guard = $this->platform instanceof GuardsUpdate ? $this->platform->refusal($update->from, $update->to) : null;

        if ($guard !== null) {
            $this->refuse($update, $guard);

            return;
        }

        if (! $this->begin->execute(new BeginTemeUpdateInput($update->id))) {
            return;
        }

        $begun = $this->updates->find($update->id);

        if ($begun !== null) {
            $this->advance($begun);
        }
    }

    /**
     * What the driver says when the site moved to the request's from version and the updater didn't: the host says
     * so, never the row; null when it has nothing to add.
     */
    private function staleSentence(TemeUpdate $update): ?string
    {
        return $this->platform instanceof GuardsUpdate ? $this->platform->staleUpdater($update->from, TemeVersion::current()) : null;
    }

    private function advance(TemeUpdate $update): void
    {
        $step = $update->currentStep();

        // Held until the workers run on the new release: until then a job they took could only be cut off. Before the
        // deploy is asked for, what it waits for decides (askForDeploy).
        match (true) {
            ! in_array($step, [UpdateStep::Deploy, UpdateStep::Web, UpdateStep::Worker, UpdateStep::WorkerLong], true) => $this->queues->release(),
            $step !== UpdateStep::Deploy || $update->state($step) !== UpdateStep::PENDING => $this->queues->hold(),
            default => null,
        };

        match ($step) {
            null => $this->end($update, UpdateStatus::Done, null),
            UpdateStep::Deploy => $this->advanceDeploy($update),
            UpdateStep::Web => $this->advanceWeb($update),
            UpdateStep::Check => $this->advanceCheck($update),
            UpdateStep::Updater => $this->advanceUpdater($update),
            default => $this->advanceHealth($update, $step),
        };
    }

    /**
     * The one step that moves the site: asks for the deploy once nothing is in flight, then waits for the deploy's own record, or the new release answering.
     */
    private function advanceDeploy(TemeUpdate $update): void
    {
        $entry = (array) $update->entry(UpdateStep::Deploy);
        $state = $update->state(UpdateStep::Deploy);

        if ($state === UpdateStep::PENDING) {
            $this->askForDeploy($update, $entry);

            return;
        }

        if ($state === UpdateStep::FAILED) {
            // Recorded failed, but the switch back was never marked: mark it now.
            $this->record($update, UpdateStep::Check, UpdateStep::FAILED, (string) ($entry['detail'] ?? ''));

            return;
        }

        $run = DB::table('deploy_runs')
            ->where('version', $update->to)
            ->when(isset($entry['runsAfter']), fn ($query) => $query->where('finished_at', '>', $entry['runsAfter']))
            ->orderByDesc('finished_at')
            ->first();

        if ($run !== null) {
            $backup = $run->backup_run_id === null ? null : (string) $run->backup_run_id;

            if ((int) $run->exit_code === 0) {
                $this->record($update, UpdateStep::Deploy, UpdateStep::DONE, null, $backup, (string) $run->id);

                return;
            }

            $this->failDeploy($update, (string) $run->sentence, $backup, (string) $run->id);

            return;
        }

        // Never switched back while the deploy may still be migrating: it waits for its record, or the hour.
        if ($this->age($entry) > (int) config('teme.updater.deploy_timeout')) {
            $this->failDeploy($update, 'The deploy didn’t record its end within an hour. See the service’s deployment log on the platform.');

            return;
        }

        if ($this->answeredInPlaceOfRecord($update, $entry)) {
            return;
        }

        // Only before the deploy ran: one that holds the lock may be changing the database, and is waited for.
        if ($this->stoppedByAPerson($entry) && ! $this->lock->heldByAnyone()) {
            $this->end($update, UpdateStatus::Failed, self::STOPPED);

            return;
        }

        $deployment = $this->counted($entry);

        if ($deployment?->state === DeploymentState::Failed && $this->age($entry) >= self::LIST_GRACE_SECONDS) {
            $this->failDeploy($update, "The platform’s deployment of Teme {$update->to} ended in error before the deploy ran. See the service’s deployment log on the platform.");

            return;
        }

        if ($deployment === null && $this->mayAskAgain($entry)) {
            // A crash after the record, a job the platform lost, or one still queued: ask once more, and only once.
            $this->askAgain($update, UpdateStep::Deploy, $entry);
        }
    }

    /**
     * Counts the new release answering, and takes it as proof the deploy ran when its record is missing: it answered
     * PROBES times in a row, the step is at least DEPLOY_PROOF_AFTER seconds old, and no deploy holds the lock, since
     * the deploy's parts may start together and the site may answer while it still migrates. Returns whether it did.
     *
     * @param  array<string, mixed>  $entry
     */
    private function answeredInPlaceOfRecord(TemeUpdate $update, array $entry): bool
    {
        $before = self::answers($entry['detail'] ?? null);
        $now = $this->probe->version() === $update->to ? $before + 1 : 0;

        if ($now >= self::PROBES && $this->age($entry) >= self::DEPLOY_PROOF_AFTER && ! $this->lock->heldByAnyone()) {
            $this->record($update, UpdateStep::Deploy, UpdateStep::DONE, "The site answers with Teme {$update->to}, but the deploy’s record is missing, so no backup is named. See the service’s log.");

            return true;
        }

        if ($now !== $before) {
            $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $now === 0 ? null : "{$now} of ".self::PROBES." answers with Teme {$update->to}");
        }

        return false;
    }

    /**
     * Asks for the deploy when no other deployment of the service runs and nothing is in flight, or says why it waits.
     *
     * @param  array<string, mixed>  $entry
     */
    private function askForDeploy(TemeUpdate $update, array $entry): void
    {
        $latest = $this->latest();
        $waited = $this->since($update->startedAt) > (int) config('teme.updater.part_timeout');

        if ($this->inFlight($latest)) {
            if ($waited) {
                $this->end($update, UpdateStatus::Failed, 'Another deployment of the Compose service was still running after 15 minutes, so nothing was changed.');
            }

            return;
        }

        $detail = null;

        $busy = $this->quiet->inFlight();

        if (in_array($busy['what'] ?? null, [SiteQuiet::BACKUP, SiteQuiet::EXPORT], true)) {
            $this->queues->holdLong();
        } else {
            $this->queues->hold();
            // Asked again now that no worker takes another job.
            $busy = $this->quiet->inFlight();
        }

        if ($busy !== null) {
            $limit = $busy['what'] === SiteQuiet::JOBS ? (int) config('teme.updater.part_timeout') : self::LONG_WAIT_SECONDS;

            if ($this->since($update->startedAt) <= $limit) {
                $words = $this->waitsFor($busy['what'], $busy['count']);

                if (($entry['detail'] ?? null) !== $words) {
                    $this->record($update, UpdateStep::Deploy, UpdateStep::PENDING, $words);
                }

                return;
            }

            $detail = self::ASKED_ANYWAY;
        }

        $finished = DB::table('deploy_runs')->max('finished_at');
        $runsAfter = $finished === null ? null : CarbonImmutable::parse((string) $finished)->format('Y-m-d\TH:i:s.uP');
        $recorded = false;

        // The driver says when its own checks have passed and before it changes anything: only then is the step
        // recorded, with the deployment the host listed before the ask and what a switch back will need.
        $began = function (?string $undo) use ($update, $detail, $runsAfter, $latest, &$recorded): void {
            $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $detail, runsAfter: $runsAfter, mark: $latest?->id, compose: $undo);
            $recorded = true;
        };

        try {
            $this->platform->start(new Start($update->to, "Teme {$update->to}", $update->from, onBegan: $began));
        } catch (PlatformRefused $refused) {
            if ($refused->asked) {
                if (! $recorded) {
                    // A driver that never said it began has asked all the same: the ask is recorded first, so the
                    // switch back has its record (issue 879).
                    $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $detail, runsAfter: $runsAfter, mark: $latest?->id);
                }

                // The host may have queued the deploy: the old release is put back.
                throw $refused;
            }

            // Nothing was deployed, and the driver has put back anything it changed: the update ends.
            $this->end($update, UpdateStatus::Failed, $refused->getMessage());

            return;
        }

        if (! $recorded) {
            // A driver with nothing to keep: recorded as soon as it has asked.
            $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $detail, runsAfter: $runsAfter, mark: $latest?->id);
        }
    }

    /**
     * What the deploy step says it waits for, which the waiting screen shows.
     *
     * @param  SiteQuiet::BACKUP|SiteQuiet::EXPORT|SiteQuiet::JOBS  $what
     */
    private function waitsFor(string $what, int $count): string
    {
        return match ($what) {
            SiteQuiet::BACKUP => 'Waiting for the backup to finish. An hour at most.',
            SiteQuiet::EXPORT => 'Waiting for the export to finish. An hour at most.',
            SiteQuiet::JOBS => 'Finishing '.($count === 1 ? '1 job' : "{$count} jobs").' first.'.($this->quiet->waiting() > 0 ? ' The rest carry on after the update.' : ''),
        };
    }

    /**
     * Whether a person stopped, at the host, the deployment this step asked for. Only a driver that says its host
     * cancels for no other reason is believed; elsewhere a cancelled deployment is a job the host lost.
     *
     * @param  array<string, mixed>  $entry
     */
    private function stoppedByAPerson(array $entry): bool
    {
        if (! $this->platform instanceof CancelledByAPerson) {
            return false;
        }

        $deployment = $this->latest();

        return $deployment !== null && $deployment->id !== ($entry['mark'] ?? null) && $deployment->state === DeploymentState::Cancelled;
    }

    /**
     * Records the deploy step failed, and the switch back as under way.
     */
    private function failDeploy(TemeUpdate $update, string $sentence, ?string $backupRunId = null, ?string $deployRunId = null): void
    {
        $this->record($update, UpdateStep::Deploy, UpdateStep::FAILED, $sentence, $backupRunId, $deployRunId);
        $this->record($update, UpdateStep::Check, UpdateStep::FAILED, $sentence);
    }

    /**
     * Watches the deployment end, then the new release answer as the site.
     */
    private function advanceWeb(TemeUpdate $update): void
    {
        $entry = (array) $update->entry(UpdateStep::Web);
        $state = $update->state(UpdateStep::Web);

        if ($state === UpdateStep::PENDING) {
            // Nothing to ask: the deploy asked for every part. The deployment it made is the one counted.
            $this->record($update, UpdateStep::Web, UpdateStep::STARTED, mark: $this->deployMark($update));

            return;
        }

        if ($state === UpdateStep::FAILED) {
            $this->record($update, UpdateStep::Check, UpdateStep::FAILED, (string) ($entry['detail'] ?? ''));

            return;
        }

        if ($this->stoppedByAPerson($entry)) {
            // The deploy's own step ran, so parts of the site may have moved: the old release is put back.
            $this->startSwitchBack($update, UpdateStep::Web, 'Someone stopped the deployment at the host after the update had begun.');

            return;
        }

        $deployment = $this->counted($entry);
        $slow = $this->age($entry) > (int) config('teme.updater.part_timeout');

        if ($deployment === null) {
            if ($slow) {
                $this->startSwitchBack($update, UpdateStep::Web, 'web didn’t finish deploying within 15 minutes.');
            } elseif ($this->mayAskAgain($entry)) {
                $this->askAgain($update, UpdateStep::Web, $entry);
            }

            return;
        }

        if ($deployment->state === DeploymentState::Failed) {
            $this->startSwitchBack($update, UpdateStep::Web, 'web’s deployment ended in error on the platform.');

            return;
        }

        if ($deployment->state !== DeploymentState::Succeeded) {
            if ($slow) {
                $this->startSwitchBack($update, UpdateStep::Web, 'web didn’t finish deploying within 15 minutes.');
            }

            return;
        }

        if ($slow) {
            $this->startSwitchBack($update, UpdateStep::Web, "web didn’t answer its health check with Teme {$update->to} within 15 minutes.");

            return;
        }

        $this->probeToward($update, UpdateStep::Web, $entry, $update->to, UpdateStep::DONE);
    }

    /**
     * Waits for one of the workers or the scheduler to run and pass its health check on the new release.
     */
    private function advanceHealth(TemeUpdate $update, UpdateStep $step): void
    {
        $entry = (array) $update->entry($step);
        $state = $update->state($step);

        if ($state === UpdateStep::PENDING) {
            $this->record($update, $step, UpdateStep::STARTED, mark: $this->deployMark($update));

            return;
        }

        if ($state === UpdateStep::FAILED) {
            $this->record($update, UpdateStep::Check, UpdateStep::FAILED, (string) ($entry['detail'] ?? ''));

            return;
        }

        if (! $this->platform instanceof HasPartHealth) {
            // The host can't say how each part stands: the step is the host's, and passes once its deployment has succeeded.
            $this->checkedByHost($update, $step, $entry);

            return;
        }

        $health = $this->health()[$step->value] ?? PartHealth::Missing;

        if ($health === PartHealth::Healthy) {
            $this->record($update, $step, UpdateStep::DONE);
        } elseif ($this->age($entry) > (int) config('teme.updater.part_timeout')) {
            $this->startSwitchBack($update, $step, "{$step->value} wasn’t healthy on Teme {$update->to} within 15 minutes.");
        }
    }

    /**
     * Passes a part the host can't read the health of once the deployment it began has succeeded.
     *
     * @param  array<string, mixed>  $entry
     */
    private function checkedByHost(TemeUpdate $update, UpdateStep $step, array $entry): void
    {
        $deployment = $this->counted($entry);

        if ($deployment?->state === DeploymentState::Succeeded) {
            $this->record($update, $step, UpdateStep::DONE, __('checked by the host'));
        } elseif ($deployment?->state === DeploymentState::Failed) {
            $this->startSwitchBack($update, $step, "{$step->value}’s deployment ended in error on the platform.");
        } elseif ($this->age($entry) > (int) config('teme.updater.part_timeout')) {
            $this->startSwitchBack($update, $step, "{$step->value} wasn’t healthy on Teme {$update->to} within 15 minutes.");
        }
    }

    /**
     * Checks once more, over every part and the site, that the new release is what runs.
     */
    private function advanceCheck(TemeUpdate $update): void
    {
        $entry = (array) $update->entry(UpdateStep::Check);

        if ($update->state(UpdateStep::Check) === UpdateStep::PENDING) {
            $this->record($update, UpdateStep::Check, UpdateStep::STARTED, mark: $this->deployMark($update));

            return;
        }

        $unhealthy = "Not every part was running Teme {$update->to} at the last check.";
        $deployment = $this->counted($entry);

        if ($deployment?->state === DeploymentState::Failed) {
            $this->startSwitchBack($update, UpdateStep::Check, $unhealthy);

            return;
        }

        $healthy = $deployment?->state === DeploymentState::Succeeded
            && ($this->platform instanceof HasPartHealth ? count(array_filter($this->health(), fn (PartHealth $health): bool => $health !== PartHealth::Healthy)) === 0 : true);

        if (! $healthy) {
            if ($this->age($entry) > (int) config('teme.updater.part_timeout')) {
                $this->startSwitchBack($update, UpdateStep::Check, $unhealthy);
            }

            return;
        }

        // Every part is healthy, but the site itself must answer too, and not for ever (issue 1577).
        if ($this->age($entry) > (int) config('teme.updater.part_timeout') && $this->probe->version() !== $update->to) {
            $this->startSwitchBack($update, UpdateStep::Check, "The site didn’t answer with Teme {$update->to} within 15 minutes of the last check.");

            return;
        }

        $this->probeToward($update, UpdateStep::Check, $entry, $update->to, UpdateStep::DONE);
    }

    /**
     * Asks, fire and forget, for the updater to restart on the new release, then ends the update: nothing waits
     * on the updater replacing itself, so a self-deploy never leaves a request open.
     */
    private function advanceUpdater(TemeUpdate $update): void
    {
        $asked = "asked to start on {$update->to}";

        // In one Application the updater is in the container the new release replaced: it is already on it.
        if (! $this->platform instanceof HasUpdaterOfItsOwn || ! $this->platform->hasUpdaterOfItsOwn()) {
            $this->record($update, UpdateStep::Updater, UpdateStep::DONE, 'runs in the site’s container');
            $this->end($update, UpdateStatus::Done, null);

            return;
        }

        // A new updater that started before the old one ended the row: nothing is left to ask.
        if (TemeVersion::current() === $update->to) {
            $this->record($update, UpdateStep::Updater, UpdateStep::DONE, $asked);
            $this->end($update, UpdateStatus::Done, null);

            return;
        }

        $state = $update->state(UpdateStep::Updater);
        $entry = (array) $update->entry(UpdateStep::Updater);

        if ($state === UpdateStep::FAILED) {
            // Recorded "not restarted", then a crash before the end: the update itself is done.
            $this->end($update, UpdateStatus::Done, null);

            return;
        }

        try {
            if ($state === UpdateStep::PENDING) {
                $this->recordAsking($update, UpdateStep::Updater);
                $this->platform->startUpdater($update->to, "Teme {$update->to}, the updater");
            } elseif ($this->counted($entry) === null) {
                if ($this->age($entry) < self::LIST_GRACE_SECONDS) {
                    return;
                }

                if ($this->mayAskAgain($entry)) {
                    $this->record($update, UpdateStep::Updater, UpdateStep::STARTED, $entry['detail'] ?? null, asks: 2);
                    $this->platform->startUpdater($update->to, "Teme {$update->to}, the updater");
                }
            }
        } catch (PlatformRefused|PlatformUnreadable) {
            // The update is done: the site runs the new release. Only the updater didn't move, and it says so.
            $this->record($update, UpdateStep::Updater, UpdateStep::FAILED, "The updater couldn’t be asked to restart on Teme {$update->to}, so it still runs {$update->from}. Set TEME_UPDATER_IMAGE to Teme {$update->to}’s image on the platform and deploy.");
            $this->end($update, UpdateStatus::Done, null);

            return;
        }

        $this->record($update, UpdateStep::Updater, UpdateStep::DONE, $asked);
        $this->end($update, UpdateStatus::Done, null);
    }

    /**
     * Counts one more answer from the site with $version, or starts the count again, and records the step
     * as $then once it has answered PROBES times in a row.
     *
     * @param  array<string, mixed>  $entry
     */
    private function probeToward(TemeUpdate $update, UpdateStep $step, array $entry, string $version, string $then): void
    {
        $before = self::answers($entry['detail'] ?? null);
        $now = $this->probe->version() === $version ? $before + 1 : 0;

        if ($now >= self::PROBES) {
            $this->record($update, $step, $then);
        } elseif ($now !== $before) {
            $this->record($update, $step, UpdateStep::STARTED, $now === 0 ? null : "{$now} of ".self::PROBES." answers with Teme {$version}");
        }
    }

    private static function answers(mixed $detail): int
    {
        return is_string($detail) && preg_match('/^(\d+) of \d+ answers with Teme /', $detail, $found) === 1 ? (int) $found[1] : 0;
    }

    /**
     * Marks the switch back as under way, and what made it needed.
     */
    private function startSwitchBack(TemeUpdate $update, UpdateStep $step, string $reason): void
    {
        // The step in hand first, so a crash between the two records is found and finished.
        if ($step !== UpdateStep::Check && $update->state($step) === UpdateStep::STARTED) {
            $this->record($update, $step, UpdateStep::FAILED, $reason);
        }

        $this->record($update, UpdateStep::Check, UpdateStep::FAILED, $reason);
    }

    /**
     * Puts the service back on the old release with one deploy of the old image, then waits for the site to
     * answer as it. The deploy step's record holds its progress: started while it is asked and watched,
     * switched back once the old release answers.
     */
    private function switchBack(TemeUpdate $update): void
    {
        $this->queues->hold();
        $state = $update->state(UpdateStep::Deploy);
        $entry = (array) $update->entry(UpdateStep::Deploy);

        if ($state === UpdateStep::SWITCHED_BACK) {
            $this->finishSwitchBack($update);

            return;
        }

        if ($state === UpdateStep::STARTED) {
            $this->settleSwitchBack($update, $entry);

            return;
        }

        $latest = $this->latest();

        // The forward deployment may still run: two deploys of one project never run at once.
        if ($latest?->state === DeploymentState::Running && $this->since($this->switchBackStartedAt($update)) <= (int) config('teme.updater.part_timeout')) {
            return;
        }

        // The deployment the host lists now is marked first, so a crash or an unreadable host after it never
        // counts the forward deployment as the switch back's.
        $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, mark: $latest?->id);
        $this->startOld($update, $entry);
    }

    /**
     * Asks the host for the old release again, with the text the deploy step kept for it.
     *
     * @param  array<string, mixed>  $entry  the deploy step's record
     *
     * @throws PlatformRefused
     */
    private function startOld(TemeUpdate $update, array $entry): void
    {
        $this->platform->start(new Start($update->from, "Teme {$update->from}, switched back", $update->to, again: true, undo: is_string($entry['compose'] ?? null) ? $entry['compose'] : null));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function settleSwitchBack(TemeUpdate $update, array $entry): void
    {
        $deployment = $this->counted($entry);
        $slow = $this->age($entry) > (int) config('teme.updater.part_timeout');

        if ($deployment === null) {
            if ($slow) {
                $this->switchBackFailed($update, 'the service didn’t finish deploying within 15 minutes');
            } elseif ($this->mayAskAgain($entry)) {
                $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $entry['detail'] ?? null, asks: 2);
                $this->startOld($update, $entry);
            }

            return;
        }

        if ($deployment->state === DeploymentState::Failed) {
            $this->switchBackFailed($update, 'the service’s deployment ended in error on the platform');

            return;
        }

        if ($deployment->state !== DeploymentState::Succeeded) {
            if ($slow) {
                $this->switchBackFailed($update, 'the service didn’t finish deploying within 15 minutes');
            }

            return;
        }

        if ($slow) {
            $this->switchBackFailed($update, "web didn’t answer its health check with Teme {$update->from} within 15 minutes");

            return;
        }

        $before = self::answers($entry['detail'] ?? null);
        $now = $this->probe->version() === $update->from ? $before + 1 : 0;

        if ($now >= self::PROBES) {
            $this->record($update, UpdateStep::Deploy, UpdateStep::SWITCHED_BACK);
            $this->finishSwitchBack($this->updates->find($update->id) ?? $update);
        } elseif ($now !== $before) {
            $this->record($update, UpdateStep::Deploy, UpdateStep::STARTED, $now === 0 ? null : "{$now} of ".self::PROBES." answers with Teme {$update->from}");
        }
    }

    /**
     * Records every step that had started as switched back, and ends the request: failed when the release never
     * got past the deploy (the backup is named on the row), switched back otherwise.
     */
    private function finishSwitchBack(TemeUpdate $update): void
    {
        $reason = (string) ($update->entry(UpdateStep::Check)['detail'] ?? '');
        $neverMoved = $update->state(UpdateStep::Web) === UpdateStep::PENDING;

        foreach (UpdateStep::cases() as $step) {
            if (! in_array($update->state($step), [UpdateStep::PENDING, UpdateStep::SWITCHED_BACK], true)) {
                $this->record($update, $step, UpdateStep::SWITCHED_BACK, $step === UpdateStep::Check ? $reason : null);
            }
        }

        $this->end($update, $neverMoved ? UpdateStatus::Failed : UpdateStatus::SwitchedBack, $reason);
    }

    private function switchBackFailed(TemeUpdate $update, string $reason): void
    {
        $this->end($update, UpdateStatus::Failed, "Switching back to {$update->from} failed too: ".rtrim($reason, '.').". Set TEME_IMAGE back to {$update->from}’s image by hand on the platform and deploy.");
    }

    /**
     * When the switch back began: the moment the last check was recorded failed.
     */
    private function switchBackStartedAt(TemeUpdate $update): ?CarbonImmutable
    {
        $finished = $update->entry(UpdateStep::Check)['finishedAt'] ?? null;

        return $finished === null ? $update->startedAt : CarbonImmutable::parse((string) $finished);
    }

    /**
     * Ends the request for a refusal that came from the platform or from Teme's guard in front of it.
     */
    private function refused(string $id, string $message): void
    {
        $update = $this->updates->find($id);

        if ($update === null || ! $update->status->isOpen()) {
            return;
        }

        match (true) {
            $update->status === UpdateStatus::Requested => $this->refuse($update, $message),
            $update->switchingBack() => $this->switchBackFailed($update, $message),
            // Nothing was asked yet: the service is as it was.
            $update->state(UpdateStep::Deploy) === UpdateStep::PENDING => $this->end($update, UpdateStatus::Failed, $message),
            // The deploy may have been queued: switch back.
            default => $this->startSwitchBack($update, $update->currentStep() ?? UpdateStep::Check, $message),
        };
    }

    /**
     * Handles a read the platform refused, which counts nothing this pass: a step never switches back on a read
     * alone, and its own time limit decides while the platform stays unreadable. The deploy step checks its hour
     * before it reads, so it waits for its own record (R8).
     */
    private function unreadable(string $id, string $message): void
    {
        $update = $this->updates->find($id);

        if ($update === null || ! $update->status->isOpen()) {
            return;
        }

        $limit = (int) config('teme.updater.part_timeout');

        if ($update->switchingBack()) {
            $waited = $update->state(UpdateStep::Deploy) === UpdateStep::STARTED
                ? $this->age((array) $update->entry(UpdateStep::Deploy))
                : $this->since($this->switchBackStartedAt($update));

            if ($waited > $limit) {
                $this->switchBackFailed($update, $message);
            }

            return;
        }

        if ($update->status === UpdateStatus::Requested || $update->state(UpdateStep::Deploy) === UpdateStep::PENDING) {
            // Nothing was asked yet: the service is as it was.
            $this->refused($id, $message);

            return;
        }

        $step = $update->currentStep();

        if ($step === null || $step === UpdateStep::Deploy || $step === UpdateStep::Updater) {
            return;
        }

        if ($this->age((array) $update->entry($step)) > $limit) {
            $this->startSwitchBack($update, $step, "Teme couldn’t check {$step->value} within 15 minutes: {$message}");
        }
    }

    /**
     * Returns the host's newest deployment, or null when it lists none; a refused read is PlatformUnreadable.
     *
     * @throws PlatformUnreadable
     */
    private function latest(): ?Deployment
    {
        return $this->platform->deployment();
    }

    /**
     * Returns each part's health, keyed by the part's name; a refused read is PlatformUnreadable.
     *
     * @return array<string, PartHealth>
     *
     * @throws PlatformUnreadable
     */
    private function health(): array
    {
        if (! $this->platform instanceof HasPartHealth) {
            return [];
        }

        return $this->platform->health();
    }

    /**
     * Ends a request the updater refused before it began; the platform's settings are untouched.
     */
    private function refuse(TemeUpdate $update, string $reason): void
    {
        $this->end($update, UpdateStatus::Failed, $reason);
    }

    private function end(TemeUpdate $update, UpdateStatus $status, ?string $error): void
    {
        $this->end->execute(new EndTemeUpdateInput($update->id, $status, $error));
        $this->queues->release();
    }

    private function record(TemeUpdate $update, UpdateStep $step, string $state, ?string $detail = null, ?string $backupRunId = null, ?string $deployRunId = null, ?int $asks = null, ?string $runsAfter = null, ?string $mark = null, ?string $compose = null): void
    {
        // A step that starts from another state has asked the platform once, as its record is made.
        $asks ??= $state === UpdateStep::STARTED && $update->state($step) !== UpdateStep::STARTED ? 1 : null;

        $this->record->execute(new RecordTemeUpdateStepInput($update->id, $step, $state, $detail, $backupRunId, $deployRunId, $asks, $runsAfter, $mark, compose: $compose));
    }

    /**
     * Records the step started, with the newest deployment the host lists now as its mark. The host is read
     * first, so a refusal there leaves the step as it was.
     */
    private function recordAsking(TemeUpdate $update, UpdateStep $step): void
    {
        $this->record($update, $step, UpdateStep::STARTED, mark: $this->latest()?->id);
    }

    /**
     * Asks once more for the deploy of the service, for a step whose deployment never listed or was lost. Its mark
     * stays: the deployment it counts is still the newest one the host listed after it.
     *
     * @param  array<string, mixed>  $entry
     */
    private function askAgain(TemeUpdate $update, UpdateStep $step, array $entry): void
    {
        $this->record($update, $step, UpdateStep::STARTED, $entry['detail'] ?? null, asks: 2);
        $this->platform->start(new Start($update->to, "Teme {$update->to}", $update->from, again: true));
    }

    /**
     * Returns the deployment the host listed before the deploy step asked, which the later steps count against.
     */
    private function deployMark(TemeUpdate $update): ?string
    {
        $mark = $update->entry(UpdateStep::Deploy)['mark'] ?? null;

        return is_string($mark) ? $mark : null;
    }

    /**
     * Whether a step that has heard nothing from the platform may ask it once more: the listing grace has
     * passed and it has asked only once. Its start is kept, so every time limit still holds.
     *
     * @param  array<string, mixed>  $entry
     */
    private function mayAskAgain(array $entry): bool
    {
        return $this->age($entry) >= self::LIST_GRACE_SECONDS && (int) ($entry['asks'] ?? 1) < 2;
    }

    /**
     * Whether a deployment is still in flight, so a second one is not asked for yet.
     */
    private function inFlight(?Deployment $deployment): bool
    {
        return in_array($deployment?->state, [DeploymentState::Queued, DeploymentState::Running], true);
    }

    /**
     * Returns the host's newest deployment when the step asked for it: not the one the host listed before the step
     * asked, and not a cancelled one, which is a job the host lost and never a failure. No clock is compared.
     *
     * @param  array<string, mixed>  $entry
     */
    private function counted(array $entry): ?Deployment
    {
        $deployment = $this->latest();

        if ($deployment === null || $deployment->id === ($entry['mark'] ?? null) || $deployment->state === DeploymentState::Cancelled) {
            return null;
        }

        return $deployment;
    }

    /**
     * Returns how many seconds ago the step started.
     *
     * @param  array<string, mixed>|null  $entry
     */
    private function age(?array $entry): int
    {
        return $this->since(isset($entry['startedAt']) ? CarbonImmutable::parse((string) $entry['startedAt']) : null);
    }

    private function since(?CarbonImmutable $moment): int
    {
        return $moment === null ? 0 : max(0, (int) $moment->diffInSeconds(CarbonImmutable::now(), false));
    }
}
