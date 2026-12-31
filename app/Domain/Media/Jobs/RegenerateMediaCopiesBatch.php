<?php

/**
 * One batch of Regenerate copies (issue 1012): the next 200 images after the
 * run's cursor each have their copies cleared and, where they had any, the
 * warm-up queued, then the run's record and the job's progress, then the next
 * batch or the end. A stopped run's next batch records that and does nothing.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Jobs;

use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\MediaVariants;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\Input\RecordMediaRegenerationStepInput;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\RecordMediaRegenerationStep;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Media\StorageKeys;
use App\Domain\Media\SvgCleaner;
use App\Domain\Support\Security\JobActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

#[Connection('database-long')]
#[Queue('long')]
final class RegenerateMediaCopiesBatch implements ShouldQueue
{
    use Queueable;

    /** The images one batch handles. */
    public const int ITEMS = 200;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Past the database connection's 90 seconds, so the job runs on database-long, whose window is 360. */
    public int $timeout = 300;

    public function __construct(
        public readonly string $runId,
        public readonly JobActor $actor,
    ) {}

    public function handle(RecordMediaRegenerationStep $record, ReportJobProgress $report, FinishJob $finish): void
    {
        $this->actor->bind();
        $actorId = $this->actor->userId;
        $run = MediaRegeneration::query()->find($this->runId);

        if ($run === null || $run->state === 'finished') {
            return;
        }

        $jobId = (string) $run->tracked_job_id;

        // A cancelled or ended job answers false: the run is stopped, and nothing more is done.
        if (! $report->execute(new ReportJobProgressInput($jobId, actorId: $actorId))) {
            $record->execute(new RecordMediaRegenerationStepInput($run->id, null, 0, 'stopped', $actorId));

            return;
        }

        $ids = DB::table('media')
            ->where('kind', 'image')
            ->when($run->cursor !== null, fn ($query) => $query->where('id', '>', $run->cursor))
            ->orderBy('id')
            ->limit(self::ITEMS)
            ->pluck('id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        foreach ($ids as $id) {
            $this->clear($id);
        }

        $last = $ids === [] ? null : $ids[array_key_last($ids)];
        $ended = count($ids) < self::ITEMS;

        $record->execute(new RecordMediaRegenerationStepInput($run->id, $last, count($ids), $ended ? 'finished' : 'running', $actorId));

        if ($ended) {
            $run->refresh();
            $finish->execute(new FinishJobInput($jobId, __('Regenerated copies of :count images.', ['count' => number_format($run->done)]), $actorId));

            return;
        }

        if (! $report->execute(new ReportJobProgressInput($jobId, advancedBy: count($ids), actorId: $actorId))) {
            $record->execute(new RecordMediaRegenerationStepInput($run->id, null, 0, 'stopped', $actorId));

            return;
        }

        self::dispatch($this->runId, $this->actor);
    }

    /**
     * Clears one image's copies and queues the warm-up for one that had any.
     * An image whose original can't be read, or that changed under the batch,
     * is left as it is.
     */
    private function clear(string $id): void
    {
        $media = Media::withTrashed()->find($id);

        if ($media === null || $media->processing === 'failed') {
            return;
        }

        $version = (int) $media->file_version;

        // A site that makes copies at once has no copies to clear: its whole set is made again, over the old one.
        if (! MediaCopies::onDemand()) {
            MediaCopies::queueWarmUp($id, $version, (int) $media->width, $this->actor);

            return;
        }

        // An SVG's copy is the drawing itself: no format or quality makes another of it.
        if ($media->extension === SvgCleaner::EXTENSION) {
            return;
        }

        $had = (array) $media->variants !== [];
        $paths = MediaCopies::pathsOf($media);

        try {
            app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($id, $version, MediaVariants::SET, [], null, $this->actor->userId));
        } catch (Throwable) {
            // A stale version or a refused record: the image is left as it is.
            return;
        }

        if (! $had) {
            return;
        }

        // What the warm-up makes again is overwritten in place, never deleted from under it.
        $format = MediaCopyFormat::extensionFor((string) $media->extension);
        $kept = array_map(fn (string $key): string => StorageKeys::variant($id, $version, (string) $media->name, $key, $format), MediaVariants::warmKeys((int) $media->width));
        $stale = array_values(array_diff($paths, $kept));

        if ($stale !== []) {
            DeleteMediaFiles::dispatch(['public' => $stale], $id);
        }

        MediaCopies::queueWarmUp($id, $version, (int) $media->width, $this->actor);
    }

    /**
     * Ends the job as failed once the queue has given up on a batch, in words
     * that say how far the run got; Retry carries on from there.
     */
    public function failed(Throwable $exception): void
    {
        $run = MediaRegeneration::query()->find($this->runId);

        if ($run === null || $run->tracked_job_id === null) {
            return;
        }

        $this->actor->bind();
        app(FailJob::class)->execute(new FailJobInput((string) $run->tracked_job_id, __('Stopped after :done of :total images: :reason', ['done' => number_format($run->done), 'total' => number_format($run->total), 'reason' => Str::limit($exception->getMessage(), 200)]), $this->actor->userId));
    }
}
