<?php

/**
 * What Tools › Updates shows: the version running, the releases after it with their notes,
 * the update check, the last deploys, the update request in hand with its steps, and the work still running. It reads only.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Backups\BackupMode;
use App\Domain\Deployment\BackupsSetUp;
use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Deployment\Queries\DeployRuns;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Operations\AskForReleaseCheck;
use App\Domain\Updates\Release;
use App\Domain\Updates\ReleaseNotes;
use App\Domain\Updates\Requests\TemeUpdate;
use App\Domain\Updates\Requests\UpdateKind;
use App\Domain\Updates\Requests\UpdateStatus;
use App\Domain\Updates\TemeVersion;
use App\Domain\Updates\UpdateChannel;
use App\Domain\Updates\UpdatePlan;
use App\Domain\Updates\Updater\UpdaterPlatforms;
use App\Domain\Updates\Updater\UpdateRunner;
use App\Domain\Updates\WhatsNew\WhatsNew;
use Illuminate\Support\Facades\DB;

final readonly class UpdatesScreen
{
    public function __construct(
        private UpdateState $state,
        private DeployRuns $deploys,
        private TemeUpdates $updates,
        private UpdatePlan $plan,
        private Heartbeats $heartbeats,
        private RunningWork $work,
        private UpdaterRefusal $refusal,
        private BackupsSetUp $backups,
        private UpdaterPlatforms $platforms,
        private WhatsNew $news,
        private SiteQuiet $quiet,
    ) {}

    /**
     * The screen's props.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $check = $this->state->check();
        $revision = config('teme.revision');
        $newest = $this->state->newest();
        $previous = $this->plan->previous();
        $newer = $this->state->newer();
        $running = array_values(array_filter($this->state->releases(), fn (Release $release): bool => TemeVersion::tagged() && $release->version === TemeVersion::current()))[0] ?? null;
        $said = $this->news->of(array_map(fn (Release $release): string => $release->version, array_slice($newer === [] && $running !== null ? [$running] : $newer, 0, CheckForUpdates::MOST_WORDS)));
        // The web container chooses no platform: the updater told it which one it runs.
        $this->platforms->learn();

        return [
            'running' => [
                'version' => TemeVersion::current(),
                'tagged' => TemeVersion::tagged(),
                'revision' => is_string($revision) ? substr($revision, 0, 12) : null,
                'channel' => UpdateChannel::current(),
                'channelSet' => UpdateChannel::isSet(),
            ],
            // Each with what it says of itself, or the changelog's words when it says nothing (issue 1918); the older of many only by name.
            'newer' => array_map(fn (Release $release, int $at): array => $this->withWords($release, $said, $at < CheckForUpdates::MOST_WORDS), $newer, array_keys($newer)),
            // What the version running brought, for a site with nothing to update to.
            'current' => $running === null || $newer !== [] ? null : $this->withWords($running, $said, true),
            // The host the updater runs on, for the details copied for support.
            'platform' => $this->platforms->shown(),
            'newest' => $newest === null ? null : $this->release($newest),
            'check' => [
                'enabled' => (bool) config('teme.updates.check'),
                'checkedAt' => $check === null ? null : $check['checkedAt']->toIso8601String(),
                'succeededAt' => $check === null ? null : $check['succeededAt']?->toIso8601String(),
                'error' => $check['error'] ?? null,
                'tokenSet' => $check['tokenSet'] ?? false,
                // Whether someone pressed Check now and the scheduler hasn't looked yet.
                'asked' => AskForReleaseCheck::waiting(),
            ],
            'deploys' => array_map(fn (array $run): array => [
                'version' => $run['version'],
                'outcome' => $run['outcome'],
                'startedAt' => $run['startedAt']->toIso8601String(),
                'finishedAt' => $run['finishedAt']->toIso8601String(),
                'migrations' => $run['migrations'],
                'backupRun' => $run['backupRun'],
                'sentence' => $run['sentence'],
            ], $this->deploys->recent()),
            'update' => ($shown = $this->updates->latestShown()) === null ? null : $this->update($shown),
            'rollback' => $previous === null ? null : ['version' => $previous, 'refusal' => $this->plan->refusal(UpdateKind::Rollback, $previous)],
            'updaterSeenAt' => $this->heartbeats->lastBeat(Heartbeats::UPDATER)?->toIso8601String(),
            // Why the updater can't run here, or what the host said to its last check (issues 1002 and 1919).
            'cannotRun' => $this->refusal->shown(),
            'canUpdate' => $newest === null ? null : $this->plan->refusal(UpdateKind::Update, $newest->version),
            // Under TEME_BACKUPS=host the host keeps the restore point, so no backup runs before a migration.
            'hostKeepsRestorePoint' => BackupMode::isHost(),
            // The same question a deploy asks before it migrates: without backups it takes none (issue 1917).
            'backsUpFirst' => ! BackupMode::isHost() && $this->backups->now(),
            // What an update would meet now, counted before the person asks for one (issue 796).
            'runningWork' => $this->work->kinds(),
            // The one thing an update waits for from beginning to end: a backup or an export (issue 2118).
            'waitsFor' => in_array($busy = $this->quiet->inFlight()['what'] ?? null, [SiteQuiet::BACKUP, SiteQuiet::EXPORT], true) ? $busy : null,
            // How long the last one took here, the only honest guess at the next (issue 2006).
            'lastTookMinutes' => $this->updates->lastTook(),
        ];
    }

    /**
     * The request the screen shows. Each step keeps the five keys the page draws; the platform's deployment IDs and the other bookkeeping stay with the updater.
     *
     * @return array{id: string, kind: string, from: string, to: string, status: string, step: ?string, steps: list<array{step: string, state: string, startedAt: ?string, finishedAt: ?string, detail: ?string}>, error: ?string, stopped: bool, backupRun: ?string, requestedBy: ?string, requestedAt: string, startedAt: ?string, finishedAt: ?string, canCancel: bool}
     */
    private function update(TemeUpdate $update): array
    {
        return [
            'id' => $update->id,
            'kind' => $update->kind->value,
            'from' => $update->from,
            'to' => $update->to,
            'status' => $update->status->value,
            'step' => $update->step?->value,
            'steps' => array_map(fn (array $entry): array => [
                'step' => $entry['step'],
                'state' => $entry['state'],
                'startedAt' => $entry['startedAt'],
                'finishedAt' => $entry['finishedAt'],
                'detail' => $entry['detail'],
            ], $update->steps),
            'error' => $update->error,
            // A person stopped it at the host before anything moved: said as that, not as an update that failed.
            'stopped' => $update->error === UpdateRunner::STOPPED,
            'backupRun' => $update->backupRunId,
            'requestedBy' => $this->requester($update->requestedBy),
            'requestedAt' => $update->requestedAt->toIso8601String(),
            'startedAt' => $update->startedAt?->toIso8601String(),
            'finishedAt' => $update->finishedAt?->toIso8601String(),
            'canCancel' => $update->status === UpdateStatus::Requested,
        ];
    }

    /**
     * @return array{version: string, prerelease: bool, security: bool, maintenance: bool, publishedAt: string, url: ?string}
     */
    private function release(Release $release): array
    {
        return [
            'version' => $release->version,
            'prerelease' => $release->prerelease,
            'security' => $release->security,
            'maintenance' => $release->maintenance,
            'publishedAt' => $release->publishedAt->toIso8601String(),
            'url' => $release->url,
        ];
    }

    /**
     * The release with its own words, else the changelog's, else neither.
     *
     * @param  array<string, array<string, mixed>>  $said
     *
     * @return array<string, mixed>
     */
    private function withWords(Release $release, array $said, bool $shown): array
    {
        $words = $shown ? ($said[$release->version] ?? null) : null;

        return [...$this->release($release), 'said' => $words, 'changes' => $shown && $words === null ? ReleaseNotes::changes($release->notes) : null];
    }

    /** Returns the name of the person who asked, or null for the operator. */
    private function requester(?int $id): ?string
    {
        $name = $id === null ? null : DB::table('users')->where('id', $id)->value('name');

        return $name === null ? null : (string) $name;
    }
}
