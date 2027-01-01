<?php

/**
 * POST /api/manage/v1/items, step by step (docs/proposals/management-api.md,
 * P3): the draft through CreateDraft as the key's person, recorded as
 * written through the key, with the people it credits and the item it
 * translates (issue 592); then its slug and author through
 * UpdateContentDetails; then PublishRevision or SchedulePublication when
 * asked. What the request names is checked before anything is written; a
 * later step's refusal keeps the draft and is answered with it.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Addresses\Addresses;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\LinkTranslationsInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\Operations\LinkTranslations;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\Operations\UpdateContentDetails;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\ManageApi\Queries\CreditablePeople;
use App\Domain\ManageApi\Queries\SiteItems;
use App\Domain\People\Operations\Input\SetBylinesInput;
use App\Domain\People\Operations\SetBylines;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class ApiItems
{
    /** The statuses a new item may be asked for. */
    public const array STATUSES = ['draft', 'published', 'scheduled'];

    /**
     * Whether a new item asked for with this status needs publish_at.
     */
    public static function needsDate(string $status): bool
    {
        return $status === 'scheduled';
    }

    public function __construct(
        private ItemParts $parts,
        private CreditablePeople $people,
        private ChangeLog $changes,
        private SiteItems $items,
        private SentPictures $pictures,
    ) {}

    /**
     * Creates the item and answers it: 201 when every step was done, 202
     * with the problem when the draft was kept but a later step refused.
     *
     * @param  array<string, mixed>|null  $document  the body as a Tiptap document
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function create(ApiCaller $caller, ApiItemRequest $request, ?array $document): array
    {
        if ($request->status !== 'draft' && ! $caller->may(ApiAbility::ContentPublish)) {
            throw ManageApiProblem::missingAbility(ApiAbility::ContentPublish);
        }

        $fields = $this->parts->fields($request->type, $request->fields, $request->featuredMedia);
        $terms = $this->parts->terms($request->terms);

        if ($request->authorId !== null && ! $this->people->has($request->authorId)) {
            throw ManageApiProblem::invalid(['author' => __('author must be the ID of a person from /people.')]);
        }

        $credits = $request->authorIds === null ? null : $this->parts->credits($request->authorIds);
        $original = $request->translationOf === null ? null : $this->original($caller, $request->translationOf);
        $this->pictures->check($caller, $document ?? []);
        $this->changes->ready($caller);

        try {
            // One write: a refused link or credit leaves no draft behind.
            $content = DB::transaction(function () use ($caller, $request, $document, $fields, $terms, $credits, $original): Content {
                $content = app(CreateDraft::class)->execute(new CreateDraftInput(
                    type: $request->type,
                    title: $request->title,
                    document: $document ?? [],
                    fields: $fields,
                    actorId: $caller->personId,
                    terms: $terms,
                    language: $request->language,
                    via: $caller->via(),
                    addsOutsidePictures: true,
                ));

                if ($credits !== null) {
                    app(SetBylines::class)->execute(new SetBylinesInput($caller->personId, (string) $content->id, $credits));
                }

                if ($original !== null) {
                    app(LinkTranslations::class)->execute(new LinkTranslationsInput([$original, (string) $content->id], $caller->personId));
                }

                return $content->refresh();
            });
        } catch (ValidationException $refusal) {
            throw ManageApiProblem::invalid($this->parts->namedAsSent($request->type, $refusal));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        try {
            if ($request->slug !== null || $request->authorId !== null) {
                app(UpdateContentDetails::class)->execute(new UpdateContentDetailsInput(
                    contentId: (string) $content->id,
                    expectedRevisionId: (string) $content->working_revision_id,
                    actorId: $caller->personId,
                    slug: $request->slug,
                    authorId: $request->authorId,
                ));
                $content = Content::query()->findOrFail($content->id);
            }

            if ($request->status === 'published') {
                $content = app(PublishRevision::class)->execute(new PublishRevisionInput(
                    contentId: (string) $content->id,
                    revisionId: (string) $content->working_revision_id,
                    actorId: $caller->personId,
                ));
            }

            if ($request->status === 'scheduled') {
                app(SchedulePublication::class)->execute(new SchedulePublicationInput(
                    contentId: (string) $content->id,
                    revisionId: (string) $content->working_revision_id,
                    action: 'publish',
                    runAt: Date::parse((string) $request->publishAt)->toIso8601String(),
                    actorId: $caller->personId,
                ));
            }
        } catch (Throwable $refusal) {
            $problem = ManageApiProblem::fromRefusal($refusal);

            if (! $problem instanceof ManageApiProblem) {
                throw $refusal;
            }

            $this->note($caller, Content::query()->findOrFail($content->id), 'draft');
            $kept = self::shape(Content::query()->findOrFail($content->id), 'draft');
            $refused = $problem->body('');
            $kept['problem'] = [
                'status' => $refused['status'],
                'code' => $refused['code'],
                'detail' => ManageApiWords::keptAsDraft().' '.$refused['detail'],
                ...(isset($refused['errors']) ? ['errors' => $refused['errors']] : []),
            ];

            return ['status' => 202, 'data' => $kept];
        }

        $content = Content::query()->findOrFail($content->id);
        $this->note($caller, $content, $request->status);

        return ['status' => 201, 'data' => self::shape($content, $request->status === 'scheduled' ? 'scheduled' : (string) $content->status)];
    }

    /**
     * The item a translation is of, by its ID as stored; refused when the caller's person can't see it.
     */
    private function original(ApiCaller $caller, string $id): string
    {
        try {
            return (string) $this->items->seen($caller, $id)[0]->id;
        } catch (ManageApiProblem) {
            throw ManageApiProblem::invalid(['translation_of' => __('translation_of must be the ID of an item of this site.')]);
        }
    }

    /** Notes the new item among what the caller did, undoing which moves it to the trash, and has its pictures copied. */
    private function note(ApiCaller $caller, Content $content, string $status): void
    {
        $this->changes->made($caller, ChangeKind::ItemCreated, (string) $content->id, (string) $content->title, ['revision' => (string) $content->working_revision_id], match ($status) {
            'published' => [ChangeKind::PUBLISHED],
            'scheduled' => [ChangeKind::SCHEDULED],
            default => [],
        });
        $this->pictures->copy($caller, (string) $content->id);
    }

    /**
     * The item as the API answers it: its ID, type, status, slug, title,
     * and its public address while it is published.
     *
     * @return array{id: string, type: string, status: string, slug: string, title: string, url: string|null}
     */
    public static function shape(Content $content, string $status): array
    {
        return [
            'id' => (string) $content->id,
            'type' => (string) $content->type,
            'status' => $status,
            'slug' => (string) $content->slug,
            'title' => (string) $content->title,
            'url' => $content->status === 'published' ? Addresses::urlFor($content) : null,
        ];
    }
}
