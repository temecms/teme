<?php

/**
 * One step of Select all matching (I-143): the next hundred rows of the run's list, as its person sees them, each through its own Operation, then the run's record and the job's progress, then the next step or the end. It carries the run's ID and its person (I-392), nothing else.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Jobs;

use App\Domain\Contents\BulkEditItem;
use App\Domain\Contents\BulkEditUndo;
use App\Domain\Contents\BulkRunWords;
use App\Domain\Contents\Exceptions\StaleRevisionException;
use App\Domain\Contents\Models\BulkRun;
use App\Domain\Contents\Operations\DeleteContentPermanently;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\RecordBulkRunStepInput;
use App\Domain\Contents\Operations\RecordBulkRunStep;
use App\Domain\Contents\Operations\RestoreContent;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Contents\Queries\ContentList;
use App\Domain\Contents\Queries\ContentListFilters;
use App\Domain\Contents\Queries\ContentPointers;
use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Support\Security\JobActor;
use App\Domain\Types\ContentTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final class AdvanceBulkRun implements ShouldQueue
{
    use Queueable;

    /** The rows one step reads and acts on. */
    public const int ROWS = 100;

    /** An edit does more to each item, publishing among it, so its steps are shorter. */
    private const int EDIT_ROWS = 25;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    /** Under the database queue's retry_after of 90 seconds, so no second worker takes the step while this one has it. */
    public int $timeout = 75;

    public function __construct(
        public readonly string $runId,
        public readonly JobActor $actor,
    ) {}

    public function handle(ContentList $list, ContentTypeRegistry $types, BulkRunWords $words, SettingsReader $settings): void
    {
        $this->actor->bind();
        $actorId = $this->actor->userId;
        $run = BulkRun::query()->find($this->runId);

        // Its person's account went, and the run with it: nothing to carry on.
        if ($run === null) {
            return;
        }

        $jobId = (string) $run->tracked_job_id;

        // A cancelled or ended job answers false, and nothing more is done (I-104).
        if (! app(ReportJobProgress::class)->execute(new ReportJobProgressInput($jobId, actorId: $actorId))) {
            return;
        }

        $type = $types->get($run->content_type);
        $filters = ContentListFilters::read($run->filters, $type, $settings->string('general', 'timezone'));
        $from = $run->after;
        $page = $run->undoes === null
            ? $list->page($filters->request($type, (int) $run->user_id, $run->action === 'edit' ? self::EDIT_ROWS : self::ROWS, after: $from))
            : self::moved($run->undoes, $from);
        $pointers = $run->action === 'edit' ? app(ContentPointers::class)->forIds(array_column($page['rows'], 'id')) : [];
        $handled = 0;
        $moved = [];
        $was = [];
        $skipped = [];
        $refusal = null;

        // One Operation per row, each in its own transaction (I-143).
        foreach ($page['rows'] as $row) {
            // Created, saved, moved or rescheduled since the person confirmed:
            // not what they chose, in whatever order the list walks (I-143).
            if (isset($row['updatedAt']) && CarbonImmutable::parse((string) $row['updatedAt'])->greaterThan($run->created_at)) {
                continue;
            }

            $handled++;

            try {
                if ($run->changes !== null) {
                    $before = $this->edit($run->changes, (string) $row['id'], $pointers[(string) $row['id']] ?? throw new ModelNotFoundException, (string) $actorId);

                    if ($before !== []) {
                        $was[(string) $row['id']] = $before;
                    }
                } elseif (isset($row['was'])) {
                    $left = app(BulkEditUndo::class)->putBack((string) $row['id'], $row['was'], (string) $actorId);

                    if ($left !== null) {
                        throw ValidationException::withMessages(['content' => $left]);
                    }
                } else {
                    $this->apply($run->action, (string) $row['id'], $actorId);
                }

                if ($run->action === 'trash') {
                    $moved[] = (string) $row['id'];
                }
            } catch (AuthorizationException) {
                $skipped[BulkRunWords::NOT_ALLOWED] = ($skipped[BulkRunWords::NOT_ALLOWED] ?? 0) + 1;
            } catch (ModelNotFoundException) {
                $skipped[BulkRunWords::GONE] = ($skipped[BulkRunWords::GONE] ?? 0) + 1;
            } catch (ValidationException|StaleRevisionException $refused) {
                $skipped[BulkRunWords::REFUSED] = ($skipped[BulkRunWords::REFUSED] ?? 0) + 1;
                $refusal ??= mb_substr(BulkEditItem::reason($refused), 0, 300);
            } catch (Throwable $interrupted) {
                // The step is tried again, and won't find what it has moved: that is kept first, for the count and the undo (issue 1546).
                if ($run->action === 'trash') {
                    app(RecordBulkRunStep::class)->execute(new RecordBulkRunStepInput($run->id, $from, null, count($moved), [], null, $actorId, $moved));
                } elseif ($was !== []) {
                    // What an edit changed is newer than the run now, so the next try passes it by.
                    app(RecordBulkRunStep::class)->execute(new RecordBulkRunStepInput($run->id, $from, null, count($was), [], null, $actorId, was: $was));
                }

                throw $interrupted;
            }
        }

        // Another worker took this step and recorded it first: it carries on, this one stops.
        if (! app(RecordBulkRunStep::class)->execute(new RecordBulkRunStepInput($run->id, $from, $page['older'], $handled, $skipped, $refusal, $actorId, $moved, $was))) {
            return;
        }

        $run->refresh();
        $skippedSoFar = array_sum($run->skipped);

        $wanted = app(ReportJobProgress::class)->execute(new ReportJobProgressInput($jobId, advancedBy: $handled, message: $words->soFar($skippedSoFar), actorId: $actorId));

        if (! $wanted) {
            return;
        }

        if ($page['older'] === null) {
            app(FinishJob::class)->execute(new FinishJobInput($jobId, $words->closing($type, $run->action, $run->done - $skippedSoFar, $run->skipped, $run->refusal), $actorId));

            return;
        }

        self::dispatch($this->runId, $this->actor);
    }

    /**
     * Ends the job as failed once the queue has given up on the step, in words
     * that say how far the run got; Retry carries on from there.
     */
    public function failed(Throwable $exception): void
    {
        $run = BulkRun::query()->find($this->runId);

        if ($run === null) {
            return;
        }

        $type = app(ContentTypeRegistry::class)->get($run->content_type);

        app(FailJob::class)->execute(new FailJobInput((string) $run->tracked_job_id, app(BulkRunWords::class)->stopped($type, $run->done), (string) $run->user_id));
    }

    /**
     * The next items a run moved to the trash, or changed and as they were
     * before, by ID, for its undo. Putting an edit back is as much work as
     * the edit, so its steps are as short.
     *
     * @return array{rows: list<array{id: string, was?: array<string, mixed>}>, older: string|null}
     */
    private static function moved(string $runId, ?string $after): array
    {
        $most = BulkRun::query()->whereKey($runId)->value('action') === 'edit' ? self::EDIT_ROWS : self::ROWS;
        $found = DB::table('bulk_run_items')->where('run_id', $runId)
            ->when($after !== null, fn (Builder $query): Builder => $query->where('content_id', '>', $after))
            ->orderBy('content_id')->limit($most + 1)->get(['content_id', 'was'])->all();
        $page = array_slice($found, 0, $most);

        return [
            'rows' => array_map(fn (stdClass $item): array => ['id' => (string) $item->content_id, ...($item->was === null ? [] : ['was' => (array) json_decode((string) $item->was, true)])], $page),
            'older' => count($found) > $most ? (string) $page[$most - 1]->content_id : null,
        ];
    }

    /**
     * Edits one item and returns what it changed, as it was before.
     *
     * @param  array{add_terms: list<string>, remove_terms: list<string>, author_id: int|null, status: string, discussion: string}  $changes
     * @param  array{type: string, status: string, workingRevisionId: string|null, terms: list<string>}  $pointer
     *
     * @return array<string, mixed>
     */
    private function edit(array $changes, string $contentId, array $pointer, string $actorId): array
    {
        $was = app(BulkEditUndo::class)->before($contentId, $pointer, $changes['add_terms'], $changes['remove_terms'], $changes['author_id'], $changes['status'], $changes['discussion']);
        app(BulkEditItem::class)->apply($contentId, $pointer, $actorId, $changes['add_terms'], $changes['remove_terms'], $changes['author_id'], $changes['status'], $changes['discussion']);

        return $was;
    }

    private function apply(string $action, string $contentId, ?string $actorId): void
    {
        $input = new ContentActionInput($contentId, $actorId);

        match ($action) {
            'trash' => app(TrashContent::class)->execute($input),
            'restore' => app(RestoreContent::class)->execute($input),
            default => app(DeleteContentPermanently::class)->execute($input),
        };
    }
}
