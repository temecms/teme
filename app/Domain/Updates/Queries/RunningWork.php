<?php

/**
 * The long-running work an update would meet (issue 796), by kind and how many, as Tools › Updates, the Tools page and
 * Tools › Jobs all count it (issue 2117): the tracked jobs not yet ended, the jobs waiting or taken on the database
 * queue, and the exports holding their lock. It reads only.
 *
 * @package Teme
 * @since   1.14.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Addresses\Jobs\RecomputeAddresses;
use App\Domain\Ai\Asking\Jobs\AnswerAiRequest;
use App\Domain\Backups\Jobs\SendBackupAlertEmails;
use App\Domain\Cache\Jobs\PurgeCdn;
use App\Domain\Cache\Jobs\WarmPages;
use App\Domain\Cache\PageWarmingJobKind;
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
use App\Domain\Media\Jobs\RegenerateMediaCopiesBatch;
use App\Domain\Media\MediaRegenerationJobKind;
use App\Domain\Notices\NoticeMail;
use App\Domain\Plugins\ImportedBlocks\ImportedBlockConversionJobKind;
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
        ImportedBlockConversionJobKind::KEY => 'plugins',
        MediaRegenerationJobKind::KEY => 'media',
        PageWarmingJobKind::KEY => 'cache',
    ];

    /** Queued work no tracked job covers, by the job's class: each job waiting or taken counts once. */
    private const array QUEUED = [
        ReadImportFile::class => 'imports',
        RecomputeAddresses::class => 'addresses',
        ReindexSearchJob::class => 'addresses',
        GenerateMediaVariants::class => 'media',
        RegenerateMediaCopiesBatch::class => 'media',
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

    /** How much of a payload is read to find the job's class: its uuid and displayName come first. */
    private const int PAYLOAD_START = 512;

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
     * The work on the queue that has no line of its own in Tools › Jobs, in words, with how many jobs are left of each.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function background(): array
    {
        $queued = $this->queued();
        $files = $queued[DeleteMediaFiles::class] ?? 0;
        // A batch of a regeneration belongs to its tracked job, which Tools › Jobs lists.
        unset($queued[DeleteMediaFiles::class], $queued[RegenerateMediaCopiesBatch::class]);
        $counts = ['files' => $files];

        foreach ($queued as $class => $count) {
            $kind = self::QUEUED[$class];
            $counts[$kind] = ($counts[$kind] ?? 0) + $count;
        }

        $labels = [
            'media' => __('Making picture sizes'),
            'files' => __('Deleting files'),
            'imports' => __('Reading an import file'),
            'addresses' => __('Updating addresses and search'),
            'cache' => __('Preparing pages'),
            'fediverse' => __('Fediverse deliveries'),
            'ai' => __('AI requests'),
            'emails' => __('Sending emails'),
        ];

        $lines = [];

        foreach ($labels as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $lines[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
            }
        }

        return $lines;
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

        // A payload names its job near its start, after its uuid, as JSON: only that start is read, never the whole
        // payload, which can be large.
        $name = 'substring(left(payload, '.self::PAYLOAD_START.") from '\"displayName\":\"([^\"]*)\"')";
        $encoded = array_map(fn (string $class): string => substr((string) json_encode($class), 1, -1), array_keys(self::QUEUED));

        foreach ($tables as [$connection, $table]) {
            $rows = DB::connection($connection)->table($table)
                ->where(fn ($query) => $query->whereNotNull('reserved_at')->orWhere('available_at', '<=', now()->getTimestamp()))
                ->whereIn(DB::raw($name), $encoded)
                ->groupByRaw($name)
                ->selectRaw("{$name} AS name, count(*) AS jobs")
                ->get();

            foreach ($rows as $row) {
                $class = (string) json_decode('"'.$row->name.'"');
                $counts[$class] = ($counts[$class] ?? 0) + (int) $row->jobs;
            }
        }

        return $counts;
    }
}
