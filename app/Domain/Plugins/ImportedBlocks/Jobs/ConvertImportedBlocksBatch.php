<?php

/**
 * One batch of Convert all for imported plugin blocks (issue 970): the next
 * 100 articles after the run's cursor that hold the block each get a new
 * revision through the editor's save Operation, as the person who started
 * the run, so the earlier text stays in History. A published article stays
 * published with the new revision. A block the plugin refuses stays as it
 * was and counts as failed. A stopped run's next batch records that and
 * does nothing.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks\Jobs;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Plugins\ImportedBlocks\ImportedConverter;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockHolders;
use App\Domain\Plugins\Operations\Input\RecordImportedBlockConversionStepInput;
use App\Domain\Plugins\Operations\RecordImportedBlockConversionStep;
use App\Domain\Support\Security\JobActor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Import\ImportedBlock;
use Throwable;

#[Connection('database-long')]
#[Queue('long')]
final class ConvertImportedBlocksBatch implements ShouldQueue
{
    use Queueable;

    /** The articles one batch handles. */
    public const int ITEMS = 100;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Past the database connection's 90 seconds, so the job runs on database-long, whose window is 360. */
    public int $timeout = 300;

    public function __construct(
        public readonly string $runId,
        public readonly JobActor $actor,
    ) {}

    public function handle(RecordImportedBlockConversionStep $record, ReportJobProgress $report, FinishJob $finish, ImportedConverters $converters): void
    {
        $this->actor->bind();
        $actorId = $this->actor->userId;
        $run = ImportedBlockConversion::query()->find($this->runId);

        if ($run === null || $run->state === 'finished') {
            return;
        }

        $jobId = (string) $run->tracked_job_id;

        if (! $report->execute(new ReportJobProgressInput($jobId, actorId: $actorId))) {
            $record->execute(new RecordImportedBlockConversionStepInput($run->id, null, 0, 0, 'stopped', $actorId));

            return;
        }

        $converter = $converters->find($run->kind, $run->name, $run->plugin);
        $ids = ImportedBlockHolders::ids($run->kind, $run->name, $run->after, self::ITEMS);

        // The plugin was turned off meanwhile: the run stops where it is, to carry on once it is back.
        if ($converter === null) {
            $record->execute(new RecordImportedBlockConversionStepInput($run->id, null, 0, 0, 'stopped', $actorId));
            // Its job ends too, or Carry on would find it still running (issue 1593).
            app(FailJob::class)->execute(new FailJobInput($jobId, __('The plugin was turned off. Carry on once it is back.'), $actorId));

            return;
        }

        $handled = 0;
        $failed = 0;

        foreach ($ids as $id) {
            [$seen, $refused] = $this->convertArticle($id, $run, $converters, $converter, $actorId);
            $handled += $seen;
            $failed += $refused;
        }

        $last = $ids === [] ? null : $ids[array_key_last($ids)];
        $ended = count($ids) < self::ITEMS;

        $record->execute(new RecordImportedBlockConversionStepInput($run->id, $last, $handled, $failed, $ended ? 'finished' : 'running', $actorId));

        if ($ended) {
            $run->refresh();
            $finish->execute(new FinishJobInput($jobId, __('Converted :done of :total “:name” blocks, :failed left as they were.', ['done' => number_format(max(0, $run->done - $run->failed)), 'total' => number_format($run->total), 'name' => $run->name, 'failed' => number_format($run->failed)]), $actorId));

            return;
        }

        if (! $report->execute(new ReportJobProgressInput($jobId, advancedBy: $handled, actorId: $actorId))) {
            $record->execute(new RecordImportedBlockConversionStepInput($run->id, null, 0, 0, 'stopped', $actorId));

            return;
        }

        self::dispatch($this->runId, $this->actor);
    }

    /**
     * Converts every matching block of one article's working revision and
     * saves it as a new revision. Returns how many blocks it looked at and
     * how many it left as they were; an article that can't be saved leaves
     * all of its blocks as they were.
     *
     * @return array{0: int, 1: int}
     */
    private function convertArticle(string $id, ImportedBlockConversion $run, ImportedConverters $converters, ImportedConverter $converter, ?string $actorId): array
    {
        $content = Content::query()->find($id);
        $working = $content === null ? null : ContentRevision::query()->find($content->working_revision_id);

        if ($content === null || $working === null) {
            return [0, 0];
        }

        $seen = 0;
        $refused = 0;
        $document = $this->walk((array) $working->document, $run, $converters, $converter, $seen, $refused);

        if ($seen === $refused) {
            return [$seen, $refused];
        }

        $wasPublished = $content->published_revision_id !== null && $content->published_revision_id === $content->working_revision_id;
        $wanted = array_map('strval', (array) $working->terms);
        $existing = $wanted === [] ? [] : DB::table('terms')->whereIn('id', $wanted)->pluck('id')->map(fn (mixed $term): string => (string) $term)->all();

        try {
            // Both or neither: a published article is never left with a draft nobody knows of (issue 1596).
            DB::transaction(function () use ($content, $working, $document, $actorId, $wanted, $existing, $wasPublished): void {
                $saved = app(SaveDraft::class)->execute(new SaveDraftInput(
                    $content->id,
                    (string) $working->title,
                    $document,
                    (array) $working->fields,
                    $content->working_revision_id,
                    $actorId,
                    array_values(array_intersect($wanted, $existing)),
                ));

                if ($wasPublished) {
                    app(PublishRevision::class)->execute(new PublishRevisionInput($content->id, (string) $saved->working_revision_id, $actorId, checkRequired: false, askBeforeSave: false));
                }
            });
        } catch (ValidationException|AuthorizationException|ModelNotFoundException) {
            // Refused or changed under the batch: every block of this article stays as it was.
            return [$seen, $seen];
        } catch (Throwable $failed) {
            report($failed);

            return [$seen, $seen];
        }

        return [$seen, $refused];
    }

    /**
     * The document with each matching block swapped for the plugin's card
     * where it converts it.
     *
     * @param  array<string, mixed>  $node
     *
     * @return array<string, mixed>
     */
    private function walk(array $node, ImportedBlockConversion $run, ImportedConverters $converters, ImportedConverter $converter, int &$seen, int &$refused): array
    {
        $attrs = (array) ($node['attrs'] ?? []);

        if (($node['type'] ?? null) === 'imported-block' && ($attrs['kind'] ?? null) === $run->kind && ($attrs['name'] ?? null) === $run->name) {
            $seen++;
            $values = $converters->convert($converter, new ImportedBlock($run->kind, $run->name, (array) ($attrs['settings'] ?? []), (string) ($attrs['original'] ?? '')));

            if ($values === null) {
                $refused++;

                return $node;
            }

            return ['type' => 'plugin-card', 'attrs' => ['id' => (string) ($attrs['id'] ?? Str::ulid()), 'card' => $converter->card->key(), 'values' => $values]];
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $at => $child) {
                if (is_array($child)) {
                    $node['content'][$at] = $this->walk($child, $run, $converters, $converter, $seen, $refused);
                }
            }
        }

        return $node;
    }

    /**
     * Ends the job as failed once the queue has given up on a batch, in words
     * that say how far the run got; Retry carries on from there.
     */
    public function failed(Throwable $exception): void
    {
        $run = ImportedBlockConversion::query()->find($this->runId);

        if ($run === null || $run->tracked_job_id === null) {
            return;
        }

        $this->actor->bind();
        app(FailJob::class)->execute(new FailJobInput((string) $run->tracked_job_id, __('Stopped after :done of :total blocks: :reason', ['done' => number_format($run->done), 'total' => number_format($run->total), 'reason' => Str::limit($exception->getMessage(), 200)]), $this->actor->userId));
    }
}
