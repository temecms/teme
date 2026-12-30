<?php

/**
 * Puts back one thing a token or a connected app changed (issue 1880), by the
 * opposite of what it did and as the person who presses Undo, whose own
 * permission it needs. When what it changed has been changed again since,
 * nothing is touched and the refusal says so: an undo never writes over
 * someone's later work.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations;

use App\Domain\Contents\Models\Content;
use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ApiMedia;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\ItemActions;
use App\Domain\ManageApi\ItemChange;
use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\ManageApi\Operations\Input\UndoChangeInput;
use App\Domain\ManageApi\SiteStructure;
use App\Domain\ManageApi\TermActions;
use App\Domain\Media\Models\Media;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class UndoChange extends BaseOperation
{
    public function __construct(
        private readonly ItemActions $items,
        private readonly ApiMedia $media,
        private readonly TermActions $terms,
        private readonly SiteStructure $structure,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        $actor = app(Actors::class)->find($input->actorId());

        if ($actor === null || ! $actor->can(ManageApiAccess::ABILITY)) {
            throw new AuthorizationException('Not permitted to undo what an app did.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        // The line is found under its lock, in perform().
    }

    /**
     * @return string what was undone, in a sentence
     */
    protected function perform(OperationInput $input): string
    {
        /** @var UndoChangeInput $input */
        $line = DB::table('api_changes')->where('id', $input->changeId)->lockForUpdate()->first(['kind', 'subject_id', 'subject_name', 'parts', 'undo', 'undone_at']);
        $kind = ChangeKind::tryFrom((string) ($line->kind ?? ''));

        if ($line === null || $kind === null || $line->undo === null || $line->undone_at !== null) {
            throw self::refused(__('This can’t be undone, or it was undone already.'));
        }

        /** @var array<string, mixed> $undo */
        $undo = json_decode((string) $line->undo, true, flags: JSON_THROW_ON_ERROR);

        try {
            $this->putBack($kind, (string) $line->subject_id, $undo, ApiCaller::asPerson((string) $input->actorId()));
        } catch (ManageApiProblem $problem) {
            throw self::refused(match ($problem->problem) {
                'changed', 'not_found' => self::changedSince(),
                'invalid_parameter' => (string) (array_values($problem->errors)[0] ?? $problem->detail),
                'forbidden' => __('You aren’t allowed to change this.'),
                default => $problem->detail,
            });
        }

        DB::table('api_changes')->where('id', $input->changeId)->update(['undone_at' => Date::now(), 'undone_by' => (int) $input->actorId()]);
        /** @var list<string> $parts */
        $parts = json_decode((string) $line->parts, true) ?? [];

        return $kind->sentence((string) $line->subject_name, $parts);
    }

    /**
     * @param  array<string, mixed>  $undo
     */
    private function putBack(ChangeKind $kind, string $id, array $undo, ApiCaller $me): void
    {
        match ($kind) {
            ChangeKind::ItemCreated => $this->still($id, $undo, fn () => $this->items->trash($me, $id)),
            ChangeKind::ItemChanged, ChangeKind::ItemReverted => $this->changeItemBack($id, $undo, $me),
            ChangeKind::ItemPublished => $this->still($id, $undo, fn () => ($undo['was'] ?? null) === null
                ? $this->items->unpublish($me, $id)
                : $this->publishAgain($id, (string) $undo['was'], (string) $undo['revision'], $me)),
            ChangeKind::ItemScheduled => $this->still($id, $undo, fn () => $this->items->cancelSchedule($me, $id)),
            ChangeKind::ItemUnscheduled => $this->still($id, $undo, fn () => Date::parse((string) $undo['at'])->isPast()
                ? throw self::refused(__('The time it was scheduled for has passed.'))
                : $this->items->publish($me, $id, (string) $undo['revision'], (string) $undo['at'])),
            ChangeKind::ItemUnpublished => $this->still($id, $undo, fn () => ($undo['was'] ?? null) === $undo['revision']
                ? $this->items->publish($me, $id, (string) $undo['revision'])
                // The draft beside the live one comes back after it, as the newest again.
                : $this->items->restoreRevision($me, $id, (string) $undo['revision'], $this->publishAgain($id, (string) $undo['was'], (string) $undo['revision'], $me))),
            ChangeKind::ItemTrashed => $this->items->untrash($me, $id),
            ChangeKind::ItemRestored => $this->items->trash($me, $id),
            ChangeKind::MediaAdded, ChangeKind::MediaRestored => $this->media->trash($me, $id),
            ChangeKind::MediaTrashed => $this->media->untrash($me, $id),
            ChangeKind::MediaChanged => $this->same(self::mediaNow($id, $undo), $undo, fn () => $this->media->update($me, $id, self::details($undo['before'] ?? null))),
            ChangeKind::TermCreated => $this->unused($id, fn () => $this->terms->delete($me, (string) $undo['taxonomy'], $id)),
            ChangeKind::TermChanged => $this->same(self::termNow($id, $undo), $undo, fn () => $this->terms->update($me, (string) $undo['taxonomy'], $id, self::details($undo['before'] ?? null))),
            ChangeKind::TypeCreated => $this->structure->deleteType($me, $id),
            ChangeKind::TypeChanged => $this->same($this->structure->madeType($id, self::names($undo)), $undo, fn () => $this->structure->updateType($me, $id, (array) $undo['before'])),
            ChangeKind::FieldAdded, ChangeKind::FieldRestored => $this->structure->removeField($me, (string) $undo['type'], $id),
            ChangeKind::FieldRemoved => $this->structure->restoreField($me, (string) $undo['type'], $id),
            ChangeKind::FieldChanged => $this->same($this->structure->madeField((string) $undo['type'], $id, self::names($undo)), $undo, fn () => $this->structure->updateField($me, (string) $undo['type'], $id, (array) $undo['before'])),
            ChangeKind::TaxonomyCreated => $this->structure->deleteTaxonomy($me, $id),
            ChangeKind::TaxonomyChanged => $this->same($this->structure->madeTaxonomy($id, self::names($undo)), $undo, fn () => $this->structure->updateTaxonomy($me, $id, (array) $undo['before'])),
            ChangeKind::ItemDeleted, ChangeKind::MediaDeleted, ChangeKind::TermDeleted, ChangeKind::TypeDeleted, ChangeKind::TaxonomyDeleted, ChangeKind::ToolRan => throw self::refused(__('This can’t be undone.')),
        };
    }

    /**
     * What it wrote, back to what was there; its address and author too.
     *
     * @param  array<string, mixed>  $undo
     */
    private function changeItemBack(string $id, array $undo, ApiCaller $me): void
    {
        $this->still($id, $undo, function (Content $content) use ($id, $undo, $me): void {
            foreach (['slug' => (string) $content->slug, 'author' => $content->author_id === null ? null : (int) $content->author_id] as $name => $now) {
                if (isset($undo[$name]) && $undo[$name]['after'] !== $now) {
                    throw self::refused(self::changedSince());
                }
            }

            $revision = (string) $undo['revision'];

            if (isset($undo['before'])) {
                $revision = (string) $this->items->restoreRevision($me, $id, (string) $undo['before'], $revision)['revision'];
            }

            if (isset($undo['slug']) || isset($undo['author'])) {
                $this->items->change($me, $id, new ItemChange($revision, slug: $undo['slug']['before'] ?? null, authorId: $undo['author']['before'] ?? null));
            }
        });
    }

    /**
     * Puts an older revision live again, and says which one is the newest then.
     */
    private function publishAgain(string $id, string $was, string $basedOn, ApiCaller $me): string
    {
        $revision = (string) $this->items->restoreRevision($me, $id, $was, $basedOn)['revision'];
        $this->items->publish($me, $id, $revision);

        return $revision;
    }

    /**
     * Runs it while the item's newest revision is the one the app left.
     *
     * @param  array<string, mixed>  $undo
     * @param  callable(Content): mixed  $does
     */
    private function still(string $id, array $undo, callable $does): void
    {
        $content = Content::query()->find($id);

        if ($content === null || (string) $content->working_revision_id !== ($undo['revision'] ?? null)) {
            throw self::refused(self::changedSince());
        }

        $does($content);
    }

    /**
     * Runs it while what the app changed is as it left it.
     *
     * @param  array<string, mixed>|null  $now
     * @param  array<string, mixed>  $undo
     * @param  callable(): mixed  $does
     */
    private function same(?array $now, array $undo, callable $does): void
    {
        // Loosely, so {"a":1,"b":2} is {"b":2,"a":1}: the database keeps no order.
        if ($now === null || $now != ($undo['after'] ?? null)) {
            throw self::refused(self::changedSince());
        }

        $does();
    }

    /**
     * Removes a term it added while nothing is filed under it: that part couldn't come back.
     *
     * @param  callable(): mixed  $does
     */
    private function unused(string $id, callable $does): void
    {
        if (DB::table('content_terms')->where('term_id', $id)->exists() || DB::table('terms')->where('parent_id', $id)->exists()) {
            throw self::refused(__('It is in use now, so it stays. Remove it from Categories or Tags if you want.'));
        }

        $does();
    }

    /**
     * @param  array<string, mixed>  $undo
     *
     * @return array<string, mixed>|null
     */
    private static function mediaNow(string $id, array $undo): ?array
    {
        return Media::query()->find($id)?->only(self::names($undo));
    }

    /**
     * @param  array<string, mixed>  $undo
     *
     * @return array<string, mixed>|null
     */
    private static function termNow(string $id, array $undo): ?array
    {
        $term = Term::query()->find($id);

        return $term === null ? null : array_intersect_key(TermActions::details($term), array_flip(self::names($undo)));
    }

    /**
     * The names of what it changed.
     *
     * @param  array<string, mixed>  $undo
     *
     * @return list<string>
     */
    private static function names(array $undo): array
    {
        return array_map(strval(...), array_keys((array) ($undo['before'] ?? [])));
    }

    /**
     * What was there before, as text by name.
     *
     * @return array<string, string|null>
     */
    private static function details(mixed $before): array
    {
        $details = [];

        foreach ((array) $before as $name => $value) {
            $details[(string) $name] = is_string($value) ? $value : null;
        }

        return $details;
    }

    private static function changedSince(): string
    {
        return __('It has been changed since, so nothing was undone.');
    }

    private static function refused(string $why): ValidationException
    {
        return ValidationException::withMessages(['change' => $why]);
    }
}
