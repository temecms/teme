<?php

/**
 * The long-running work an update would meet (issue 796), by kind and how many, for the Update screen's warning: the
 * tracked jobs not yet ended, the jobs waiting or taken on the database queue, and the exports holding their lock.
 * It reads only; nothing is paused.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Ai\Asking\Jobs\AnswerAiRequest;
use App\Domain\Backups\Jobs\SendBackupAlertEmails;
use App\Domain\Cache\Jobs\PurgeCdn;
use App\Domain\Cache\Jobs\WarmPages;
use App\Domain\Cache\PurgeDeferredPages;
use App\Domain\Comments\Jobs\SendCommentApprovedEmail;
use App\Domain\Comments\Jobs\SendCommentWaitingEmails;
use App\Domain\Contents\BulkRunJobKind;
use App\Domain\Contents\Jobs\ReindexSearchJob;
use App\Domain\Contents\Tree\SubtreeJobKind;
use App\Domain\Export\ExportsRunning;
use App\Domain\Fediverse\Jobs\ProcessInboxActivity;
use App\Domain\Fediverse\Publishing\Jobs\DeliverActivity;
use App\Domain\Fediverse\Sockets\ActivityHandlerJobKind;
use App\Domain\Import\File\Jobs\ReadImportFile;
use App\Domain\Import\Tracking\ImportJobKind;
use App\Domain\Import\Tracking\PageParentsJobKind;
use App\Domain\Jobs\JobState;
use App\Domain\Media\Jobs\DeleteMediaFiles;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Notices\NoticeMail;
use App\Domain\Plugins\Jobs\PluginJobKind;
use App\Domain\Privacy\Notifications\PersonalDataErased;
use App\Domain\Privacy\Notifications\PersonalDataExported;
use App\Domain\Updates\Jobs\SendTemeUpdateEmails;
use App\Domain\Users\Notifications\InvitationLink;
use App\Domain\Users\Notifications\PasswordChangedNotice;
use App\Domain\Users\Notifications\ResetPasswordLink;
use Illuminate\Support\Facades\DB;

final readonly class RunningWork
{
    /** The kinds, in the order the screen names them. */
    public const array KINDS = ['imports', 'exports', 'bulk', 'addresses', 'media', 'cache', 'fediverse', 'plugins', 'ai', 'emails'];

    /** Tracked work by its job kind's key: each job not yet ended counts once. */
    private const array TRACKED = [
        ImportJobKind::KEY => 'imports',
        PageParentsJobKind::KEY => 'imports',
        BulkRunJobKind::KEY => 'bulk',
        SubtreeJobKind::KEY => 'addresses',
        ActivityHandlerJobKind::KEY => 'fediverse',
        PluginJobKind::KEY => 'plugins',
    ];

    /** Queued work no tracked job covers, by the job's class: each job waiting or taken counts once. */
    private const array QUEUED = [
        ReadImportFile::class => 'imports',
        RecomputeAddresses::class => 'addresses',
        ReindexSearchJob::class => 'addresses',
        GenerateMediaVariants::class => 'media',
        DeleteMediaFiles::class => 'media',
        WarmPages::class => 'cache',
        PurgeCdn::class => 'cache',
        PurgeDeferredPages::class => 'cache',
        DeliverActivity::class => 'fediverse',
        ProcessInboxActivity::class => 'fediverse',
        AnswerAiRequest::class => 'ai',
        SendTemeUpdateEmails::class => 'emails',
        SendCommentWaitingEmails::class => 'emails',
        SendCommentApprovedEmail::class => 'emails',
        SendBackupAlertEmails::class => 'emails',
        // A queued notification is named on the queue by its own class.
        NoticeMail::class => 'emails',
        InvitationLink::class => 'emails',
        ResetPasswordLink::class => 'emails',
        PasswordChangedNotice::class => 'emails',
        PersonalDataExported::class => 'emails',
        PersonalDataErased::class => 'emails',
    ];

    public function __construct(private ExportsRunning $exports) {}

    /**
     * Returns each kind with work running or waiting to run now, in the screen's order, with how many; an empty
     * list when the site is quiet.
     *
     * @return list<array{kind: string, count: int}>
     */
    public function kinds(): array
    {
        $counts = array_fill_keys(self::KINDS, 0);

        foreach ($this->tracked() as $key => $count) {
            $counts[self::TRACKED[$key]] += $count;
        }

        foreach ($this->queued() as $class => $count) {
            $counts[self::QUEUED[$class]] += $count;
        }

        $counts['exports'] += $this->exports->count();

        $kinds = [];

        foreach ($counts as $kind => $count) {
            if ($count > 0) {
                $kinds[] = ['kind' => $kind, 'count' => $count];
            }
        }

        return $kinds;
    }

    /**
     * Tracked jobs waiting or running, by kind key.
     *
     * @return array<string, int>
     */
    private function tracked(): array
    {
        return DB::table('tracked_jobs')
            ->whereIn('kind', array_keys(self::TRACKED))
            ->whereIn('state', [JobState::Waiting->value, JobState::Running->value])
            ->groupBy('kind')
            ->selectRaw('kind, count(*) AS jobs')
            ->pluck('jobs', 'kind')
            ->map(fn (mixed $jobs): int => (int) $jobs)
            ->all();
    }

    /**
     * Queued jobs taken by a worker, or due now, by class, read from each database queue's table once. A job put off
     * until later (a delivery's next try, a purge the CDN asked to wait for) isn't counted: the update never meets it.
     *
     * @return array<string, int>
     */
    private function queued(): array
    {
        $counts = [];
        $tables = [];

        foreach (['database', 'database-long'] as $queue) {
            $connection = config("queue.connections.{$queue}.connection");
            $connection = is_string($connection) ? $connection : (string) config('database.default');
            $table = (string) config("queue.connections.{$queue}.table", 'jobs');
            $tables["{$connection}\0{$table}"] = [$connection, $table];
        }

        foreach ($tables as [$connection, $table]) {
            $rows = DB::connection($connection)->table($table)
                ->where(fn ($query) => $query->whereNotNull('reserved_at')->orWhere('available_at', '<=', now()->getTimestamp()))
                ->whereIn(DB::raw("payload::jsonb ->> 'displayName'"), array_keys(self::QUEUED))
                ->groupByRaw("payload::jsonb ->> 'displayName'")
                ->selectRaw("payload::jsonb ->> 'displayName' AS name, count(*) AS jobs")
                ->get();

            foreach ($rows as $row) {
                $counts[(string) $row->name] = ($counts[(string) $row->name] ?? 0) + (int) $row->jobs;
            }
        }

        return $counts;
    }
}
