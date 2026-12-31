<?php

/**
 * What an outside tool may do to an item that exists (issues 1878, 1880),
 * each through the Operation a person's own click runs, as the person the
 * key acts as: the key's abilities are asked here, the person's permission
 * by the Operation. The management API's addresses and the direct
 * connection both come through here, so neither can do more than the other.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CancelScheduledPublication;
use App\Domain\Contents\Operations\DeleteContentPermanently;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\RestoreRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\RestoreContent;
use App\Domain\Contents\Operations\RestoreRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Contents\Operations\UpdateContentDetails;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\ManageApi\Queries\CreditablePeople;
use App\Domain\ManageApi\Queries\SiteItems;
use App\Domain\People\Credits;
use App\Domain\People\Operations\Input\SetBylinesInput;
use App\Domain\People\Operations\SetBylines;
use Closure;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class ItemActions
{
    public function __construct(
        private SiteItems $items,
        private ItemParts $parts,
        private CreditablePeople $people,
        private ChangeLog $changes,
        private SentPictures $pictures,
    ) {}

    /**
     * Changes what the change names, as a new revision, and nothing else.
     * What readers see stays as it is until it is published; the address and
     * the author of a live item show at once, so they need content.publish.
     *
     * @return array<string, mixed> the item as it is now
     */
    public function change(ApiCaller $caller, string $id, ItemChange $change): array
    {
        $caller->need(ApiAbility::ContentChange);
        $content = $this->item($caller, $id, $change->basedOn);

        if (! $change->changesRevision() && ! $change->changesDetails()) {
            throw ManageApiProblem::invalid(['title' => __('Name what to change, such as title, body, terms or fields.')]);
        }

        if ($change->changesDetails() && $content->status === 'published') {
            $caller->need(ApiAbility::ContentPublish);
        }

        if ($change->authorId !== null && ! $this->people->has($change->authorId)) {
            throw ManageApiProblem::invalid(['author' => __('author must be the ID of a person from /people.')]);
        }

        $fields = $this->parts->fields((string) $content->type, $change->fields, $change->featuredMedia);
        $terms = $this->parts->terms($change->terms);
        $was = self::details($content);

        if ($change->document !== null) {
            $this->pictures->check($caller, $change->document, $change->basedOn);
        }

        // One change: a refused address leaves the text as it was, too.
        $this->run($caller, $content, fn () => DB::transaction(function () use ($caller, $content, $change, $fields, $terms): void {
            $revisionId = $change->basedOn;

            if ($change->changesRevision()) {
                $now = ContentRevision::query()->findOrFail($revisionId);
                $revisionId = (string) app(SaveDraft::class)->execute(new SaveDraftInput(
                    contentId: (string) $content->id,
                    title: $change->title ?? (string) $now->title,
                    document: $change->document ?? (array) $now->document,
                    fields: [...(array) $now->fields, ...$fields],
                    expectedRevisionId: $revisionId,
                    actorId: $caller->personId,
                    terms: $change->terms === [] ? array_map(strval(...), (array) $now->terms) : $this->termsAfter($now, array_keys($change->terms), $terms),
                    via: $caller->via(),
                    addsOutsidePictures: true,
                ))->working_revision_id;
            }

            if ($change->credits !== null) {
                app(SetBylines::class)->execute(new SetBylinesInput($caller->personId, (string) $content->id, $change->credits));
            }

            if ($change->slug !== null || $change->authorId !== null) {
                app(UpdateContentDetails::class)->execute(new UpdateContentDetailsInput(
                    contentId: (string) $content->id,
                    expectedRevisionId: $revisionId,
                    actorId: $caller->personId,
                    slug: $change->slug,
                    authorId: $change->authorId,
                ));
            }
        }));

        $now = Content::query()->findOrFail($content->id);
        $is = self::details($now);
        $this->note($caller, ChangeKind::ItemChanged, $now, [
            'revision' => (string) $now->working_revision_id,
            ...($change->changesRevision() ? ['before' => $change->basedOn] : []),
            ...array_map(fn (string $name): array => ['before' => $was[$name], 'after' => $is[$name]], array_filter(['slug' => 'slug', 'author' => 'author', 'credits' => 'credits'], fn (string $name): bool => $was[$name] !== null && $was[$name] !== $is[$name])),
        ], $change->parts());

        if ($change->document !== null) {
            $this->pictures->copy($caller, (string) $content->id);
        }

        return $this->now($content);
    }

    /**
     * What a change may touch beside the revision, as it is now: the address,
     * the owner, and the credits by their keys, [] while it credits its owner.
     *
     * @return array{slug: string, author: int|null, credits: list<string>}
     */
    public static function details(Content $content): array
    {
        return [
            'slug' => (string) $content->slug,
            'author' => $content->author_id === null ? null : (int) $content->author_id,
            'credits' => app(Credits::class)->bylines((string) $content->id),
        ];
    }

    /**
     * Puts the item's working revision live: now, or at a time to come.
     *
     * @param  string|null  $at  a date and time with its offset, or null for now
     *
     * @return array<string, mixed>
     */
    public function publish(ApiCaller $caller, string $id, string $basedOn, ?string $at = null): array
    {
        $caller->need(ApiAbility::ContentPublish, ApiAbility::ContentChange);
        $content = $this->item($caller, $id, $basedOn);
        $live = $content->status === 'published';
        $was = $live ? (string) $content->published_revision_id : null;

        $this->run($caller, $content, fn (): mixed => $at === null
            ? app(PublishRevision::class)->execute(new PublishRevisionInput((string) $content->id, $basedOn, $caller->personId))
            : app(SchedulePublication::class)->execute(new SchedulePublicationInput(
                (string) $content->id, $basedOn, $live ? 'update' : 'publish', Date::parse($at)->toIso8601String(), $caller->personId,
            )));
        // Publishing what is live already changes nothing a person would put back.
        $this->note($caller, $at === null ? ChangeKind::ItemPublished : ChangeKind::ItemScheduled, $content, $was === $basedOn ? null : ['revision' => $basedOn, 'was' => $was]);

        return $this->now($content);
    }

    /**
     * Takes the item off the site, back to a draft.
     *
     * @return array<string, mixed>
     */
    public function unpublish(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentPublish, ApiAbility::ContentChange);

        return $this->act($caller, $id, UnpublishContent::class, ChangeKind::ItemUnpublished, fn (Content $was): array => [
            'revision' => (string) $was->working_revision_id, 'was' => (string) $was->published_revision_id,
        ]);
    }

    /**
     * Forgets the time the item was to be published or updated.
     *
     * @return array<string, mixed>
     */
    public function cancelSchedule(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentPublish, ApiAbility::ContentChange);

        return $this->act($caller, $id, CancelScheduledPublication::class, ChangeKind::ItemUnscheduled, fn (Content $was): ?array => $was->scheduled_for === null ? null : [
            'revision' => (string) $was->working_revision_id, 'at' => Date::parse($was->scheduled_for)->toIso8601String(),
        ]);
    }

    /**
     * Brings an older revision back as a new working one; what is live stays.
     *
     * @return array<string, mixed>
     */
    public function restoreRevision(ApiCaller $caller, string $id, string $revisionId, string $basedOn): array
    {
        $caller->need(ApiAbility::ContentChange);
        $content = $this->item($caller, $id, $basedOn);

        if (! ContentRevision::query()->where('content_id', $content->id)->whereKey($revisionId)->exists()) {
            throw ManageApiProblem::notFound(ManageApiWords::noRevision($revisionId));
        }

        // The person's own unsaved work isn't the tool's to throw away.
        $this->run($caller, $content, fn (): mixed => app(RestoreRevision::class)->execute(new RestoreRevisionInput(
            (string) $content->id, $revisionId, $caller->personId, $basedOn, keepAutosaves: true, via: $caller->via(),
        )));
        $now = $this->now($content);
        $this->note($caller, ChangeKind::ItemReverted, $content, ['revision' => $now['revision'], 'before' => $basedOn]);
        // It may be from before its pictures were copied.
        $this->pictures->copy($caller, (string) $content->id);

        return $now;
    }

    /**
     * Moves the item to the trash. A live one leaves the site, which needs
     * content.publish too.
     *
     * @return array<string, mixed>
     */
    public function trash(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentTrash);

        if ($this->item($caller, $id)->status === 'published') {
            $caller->need(ApiAbility::ContentPublish);
        }

        return $this->act($caller, $id, TrashContent::class, ChangeKind::ItemTrashed, fn (): array => []);
    }

    /**
     * Brings the item back from the trash as it was. One that was live is
     * live again, which needs content.publish too.
     *
     * @return array<string, mixed>
     */
    public function untrash(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentTrash);
        $content = $this->items->seen($caller, $id)[0];

        if (! $content->trashed()) {
            throw ManageApiProblem::invalid(['item' => __('This item isn’t in the trash.')]);
        }

        if ($content->status === 'published') {
            $caller->need(ApiAbility::ContentPublish);
        }

        return $this->act($caller, $id, RestoreContent::class, ChangeKind::ItemRestored, fn (): array => []);
    }

    /**
     * Deletes the item for good: only one that is in the trash already, as for a person.
     *
     * @return array{id: string, deleted: true}
     */
    public function delete(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentDelete);
        $content = $this->items->seen($caller, $id)[0];
        $this->run($caller, $content, fn (): mixed => app(DeleteContentPermanently::class)->execute(new ContentActionInput((string) $content->id, $caller->personId)));
        $this->note($caller, ChangeKind::ItemDeleted, $content, null);

        return ['id' => (string) $content->id, 'deleted' => true];
    }

    /**
     * The item, not in the trash, refused when it has moved on from the
     * revision the caller read.
     */
    private function item(ApiCaller $caller, string $id, ?string $basedOn = null): Content
    {
        $content = $this->items->seen($caller, $id)[0];

        if ($content->trashed()) {
            throw ManageApiProblem::invalid(['item' => __('This item is in the trash. Bring it back first.')]);
        }

        if ($basedOn !== null && $basedOn !== (string) $content->working_revision_id) {
            throw ManageApiProblem::changed((string) $content->working_revision_id);
        }

        return $content;
    }

    /**
     * Runs an Operation that takes the item alone.
     *
     * @param  class-string<UnpublishContent|CancelScheduledPublication|TrashContent|RestoreContent>  $operation
     * @param  Closure(Content): (array<string, mixed>|null)  $undo  what putting it back takes, from the item as it was
     *
     * @return array<string, mixed>
     */
    private function act(ApiCaller $caller, string $id, string $operation, ChangeKind $kind, Closure $undo): array
    {
        $content = $this->items->seen($caller, $id)[0];
        $back = $undo($content);
        $this->run($caller, $content, fn (): mixed => app($operation)->execute(new ContentActionInput((string) $content->id, $caller->personId)));
        $this->note($caller, $kind, $content, $back);

        return $this->now($content);
    }

    /**
     * @param  array<string, mixed>|null  $undo
     * @param  list<string>  $parts
     */
    private function note(ApiCaller $caller, ChangeKind $kind, Content $content, ?array $undo, array $parts = []): void
    {
        $this->changes->made($caller, $kind, (string) $content->id, (string) $content->title, $undo, $parts);
    }

    /**
     * Runs it, and turns a refusal into the API's own, named as it was sent.
     *
     * @param  Closure(): mixed  $does
     */
    private function run(ApiCaller $caller, Content $content, Closure $does): void
    {
        $this->changes->ready($caller);

        try {
            $does();
        } catch (ValidationException $refusal) {
            throw ManageApiProblem::invalid($this->parts->namedAsSent((string) $content->type, $refusal));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }
    }

    /**
     * The revision's terms with those of the named taxonomies replaced.
     *
     * @param  list<string>  $taxonomies
     * @param  list<string>  $given
     *
     * @return list<string>
     */
    private function termsAfter(ContentRevision $now, array $taxonomies, array $given): array
    {
        $had = array_map(strval(...), (array) $now->terms);
        $replaced = $had === [] ? [] : DB::table('terms')->whereIn('id', $had)->whereIn('taxonomy', $taxonomies)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        return [...array_values(array_diff($had, $replaced)), ...$given];
    }

    /**
     * The item as it is now, in short, with the revision the next change is made from.
     *
     * @return array<string, mixed>
     */
    private function now(Content $content): array
    {
        $now = Content::withTrashed()->findOrFail($content->id);

        return [
            ...ApiItems::shape($now, $now->trashed() ? 'trash' : (string) $now->status),
            'revision' => (string) $now->working_revision_id,
            'has_unpublished_changes' => $now->published_revision_id !== null && $now->published_revision_id !== $now->working_revision_id,
            'scheduled_for' => $now->scheduled_for === null ? null : Date::parse($now->scheduled_for)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
