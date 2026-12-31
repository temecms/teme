<?php

/**
 * Undoing a Bulk Edit (issue 2046): what one item was before it, only as far
 * as the edit changes it, and putting that back through the same Operations.
 * An item whose status changed since is left alone. A time that has passed
 * can't be put back: the item stays a draft, and says so.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Comments\Operations\Input\SetDiscussionInput;
use App\Domain\Comments\Operations\SetDiscussion;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Contents\Operations\UpdateContentDetails;
use App\Domain\Contents\Queries\ContentPointers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Was array{added?: list<string>, removed?: list<string>, author?: int, discussion?: string, status?: array{from: string, to: string, working: string, live: string|null, revision: string|null, runAt: string|null}}
 */
final readonly class BulkEditUndo
{
    public function __construct(private ContentPointers $pointers) {}

    /**
     * What the edit is about to change on this item, as it is now; nothing
     * for an item the edit leaves as it is.
     *
     * @param  array{type: string, status: string, workingRevisionId: string|null, terms: list<string>}  $pointer
     * @param  list<string>  $addTerms
     * @param  list<string>  $removeTerms
     *
     * @return Was
     */
    public function before(string $contentId, array $pointer, array $addTerms, array $removeTerms, ?int $authorId, string $status, string $discussion): array
    {
        $item = DB::table('contents')->where('id', $contentId)->first(['author_id', 'comment_status', 'published_revision_id']);

        if ($item === null) {
            return [];
        }

        $added = array_values(array_diff(array_unique($addTerms), $pointer['terms'], $removeTerms));
        $removed = array_values(array_intersect($pointer['terms'], $removeTerms));
        $scheduled = $pointer['status'] === 'scheduled'
            ? DB::table('scheduled_publications')->where('content_id', $contentId)->whereNull('completed_at')->whereNull('failed_at')->whereNull('cancelled_at')->first(['revision_id', 'run_at'])
            : null;

        return [
            ...($added === [] ? [] : ['added' => $added]),
            ...($removed === [] ? [] : ['removed' => $removed]),
            ...($authorId === null || $authorId === (int) $item->author_id ? [] : ['author' => (int) $item->author_id]),
            ...($discussion === 'keep' || $discussion === $item->comment_status ? [] : ['discussion' => (string) $item->comment_status]),
            ...($status === 'keep' || $status === $pointer['status'] ? [] : ['status' => [
                'from' => $pointer['status'],
                'to' => $status,
                'working' => (string) $pointer['workingRevisionId'],
                'live' => $item->published_revision_id === null ? null : (string) $item->published_revision_id,
                'revision' => $scheduled === null ? null : (string) $scheduled->revision_id,
                'runAt' => $scheduled === null ? null : (string) $scheduled->run_at,
            ]]),
        ];
    }

    /**
     * Puts one item back as it was, all of it or nothing. Throws what its
     * Operations throw, so the caller reports the item as skipped; returns
     * what couldn't be put back with the rest, or null.
     *
     * @param  Was  $was
     */
    public function putBack(string $contentId, array $was, string $actorId): ?string
    {
        return DB::transaction(fn (): ?string => $this->restore($contentId, $was, $actorId));
    }

    /**
     * @param  Was  $was
     */
    private function restore(string $contentId, array $was, string $actorId): ?string
    {
        $now = $this->pointers->forIds([$contentId])[$contentId] ?? throw new ModelNotFoundException;
        $status = $was['status'] ?? null;

        // The edit's own status step was refused: there is nothing of it to put back.
        if ($status !== null && $now['status'] === $status['from']) {
            $status = null;
        }

        if ($status !== null && $now['status'] !== $status['to']) {
            throw ValidationException::withMessages(['content' => __('Someone changed this item meanwhile.')]);
        }

        $terms = array_values(array_unique([...array_diff($now['terms'], $was['added'] ?? []), ...($was['removed'] ?? [])]));

        // Before the status, so a live item isn't changed in front of readers twice.
        if ($status !== null && $status['to'] === 'published') {
            app(UnpublishContent::class)->execute(new ContentActionInput($contentId, $actorId));
        }

        if ($terms !== $now['terms'] || isset($was['author'])) {
            app(UpdateContentDetails::class)->execute(new UpdateContentDetailsInput($contentId, (string) $now['workingRevisionId'], $actorId, authorId: $was['author'] ?? null, terms: $terms === $now['terms'] ? null : $terms));
        }

        if (isset($was['discussion'])) {
            app(SetDiscussion::class)->execute(new SetDiscussionInput($contentId, $was['discussion'], $actorId));
        }

        if ($status === null) {
            return null;
        }

        $working = (string) ($this->pointers->forIds([$contentId])[$contentId]['workingRevisionId'] ?? '');
        // The revision it had, or the one that now stands for it: putting its details back writes a new one.
        $same = fn (?string $revision): string => $revision === null || $revision === $status['working'] ? $working : $revision;

        if ($status['from'] === 'published') {
            app(PublishRevision::class)->execute(new PublishRevisionInput($contentId, $same($status['live']), $actorId));
        } elseif ($status['from'] === 'scheduled' && $status['runAt'] !== null) {
            if (CarbonImmutable::parse($status['runAt'])->isPast()) {
                return __('Its time has passed, so it stays a draft.');
            }

            app(SchedulePublication::class)->execute(new SchedulePublicationInput($contentId, $same($status['revision']), 'publish', $status['runAt'], $actorId));
        }

        return null;
    }
}
