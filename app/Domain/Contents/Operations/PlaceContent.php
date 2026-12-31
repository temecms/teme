<?php

/**
 * Puts an item in its place in its type's tree (issue 57): under a parent or
 * at the top, and first, last or right after another item there. A new parent
 * goes through UpdateContentDetails, so its address and those of the pages
 * under it follow, each old one sending readers on. The items there are then
 * numbered 0, 1, 2 again in one statement; an order alone moves no address and
 * writes no revision, since it is not an edit.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations;

use App\Domain\Addresses\Addresses;
use App\Domain\Addresses\Paths;
use App\Domain\Cache\PageTags;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PlaceContentInput;
use App\Domain\Contents\Operations\Input\UpdateContentDetailsInput;
use App\Domain\Contents\PlacedContent;
use App\Domain\Contents\Tree\TreeLock;
use App\Domain\Contents\Tree\TreePlace;
use App\Domain\Contents\Tree\TreeRules;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class PlaceContent extends BaseOperation
{
    /** The most items numbered again at a time. */
    public const int MOST = 1000;

    protected function authorize(OperationInput $input): void
    {
        /** @var PlaceContentInput $input */
        $user = app(Actors::class)->find($input->actorId());
        $content = Content::withTrashed()->findOrFail($input->contentId);

        // It renumbers the items beside it, which are other people's too.
        if ($user === null || ! $user->can(app(ContentTypeRegistry::class)->ability((string) $content->type, 'edit.any'))) {
            throw new AuthorizationException('Not permitted to move this content.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PlaceContentInput $input */
        $content = Content::withTrashed()->findOrFail($input->contentId);
        $type = app(ContentTypeRegistry::class)->get((string) $content->type);

        if (! $type->hierarchical) {
            throw ValidationException::withMessages(['parent' => __(':plural cannot have a parent.', ['plural' => $type->plural])]);
        }

        if ($content->trashed()) {
            throw ValidationException::withMessages(['content' => __('Restore it from the trash first.')]);
        }

        $refusal = app(TreeRules::class)->refusal($content, $input->parentId);

        if ($refusal !== null) {
            throw ValidationException::withMessages(['parent' => $refusal]);
        }
    }

    protected function perform(OperationInput $input): PlacedContent
    {
        /** @var PlaceContentInput $input */
        $type = (string) Content::withTrashed()->whereKey($input->contentId)->value('type');
        TreeLock::take($type);

        $content = Content::query()->lockForUpdate()->findOrFail($input->contentId);
        $id = (string) $content->id;
        $wasUnder = $content->parent_id;
        $wasAfter = $this->before($content);
        $addressBefore = $this->address($content);
        $parentChanges = $wasUnder !== $input->parentId;

        if ($parentChanges) {
            // Checked again under the tree lock, with the addresses it would take.
            app(UpdateContentDetails::class)->execute(new UpdateContentDetailsInput(
                contentId: $id,
                expectedRevisionId: (string) $content->working_revision_id,
                actorId: $input->actorId,
                place: new TreePlace($input->parentId),
            ));
        }

        $step = $parentChanges && $input->after === PlaceContentInput::LAST ? 0 : $this->order($type, $id, $input);

        return new PlacedContent(
            title: (string) $content->title,
            addressBefore: $addressBefore,
            addressAfter: $parentChanges ? $this->address($content) : $addressBefore,
            parentChanged: $parentChanges,
            step: $parentChanges ? 0 : $step,
            wasUnder: $wasUnder === null ? null : (string) $wasUnder,
            wasAfter: $wasAfter,
        );
    }

    /**
     * Numbers the items under the parent again, this one in its new place;
     * answers how many places it went, up or down.
     */
    private function order(string $type, string $id, PlaceContentInput $input): int
    {
        $there = $this->siblings($type, $input->parentId)
            ->orderBy('position')
            ->orderBy('id')
            ->limit(self::MOST + 1)
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn (mixed $each): string => (string) $each)
            ->all();

        if (count($there) > self::MOST) {
            throw ValidationException::withMessages(['after' => __('There are more than :most pages here, too many to put in order. Move some under another page first.', ['most' => number_format(self::MOST)])]);
        }

        $from = (int) array_search($id, $there, true);
        $others = array_values(array_diff($there, [$id]));
        $to = match ($input->after) {
            PlaceContentInput::FIRST => 0,
            PlaceContentInput::LAST => count($others),
            default => ($at = array_search($input->after, $others, true)) === false
                ? throw ValidationException::withMessages(['after' => __('The pages here changed since you opened this. Look again, then move it.')])
                : $at + 1,
        };

        array_splice($others, $to, 0, [$id]);

        // Rows already in their place are left alone, and updated_at stays: an order is not an edit.
        $changed = DB::update(<<<'SQL'
            UPDATE contents SET position = v.ord - 1
            FROM unnest(?::char(26)[]) WITH ORDINALITY AS v(id, ord)
            WHERE contents.id = v.id AND contents.position <> v.ord - 1
            SQL, ['{'.implode(',', $others).'}']);

        if ($changed > 0 && $input->parentId !== null) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::CONTENT, $input->parentId, [PageTags::childrenOf($input->parentId)]));
        }

        return $to - $from;
    }

    /**
     * The item right before this one among those under the same parent, or FIRST.
     */
    private function before(Content $content): string
    {
        $before = $this->siblings((string) $content->type, $content->parent_id)
            ->whereRaw('(position, id) < (?, ?::char(26))', [$content->position, $content->id])
            ->orderByDesc('position')
            ->orderByDesc('id')
            ->value('id');

        return $before === null ? PlaceContentInput::FIRST : (string) $before;
    }

    /**
     * @return Builder<Content>
     */
    private function siblings(string $type, ?string $parentId): Builder
    {
        return Content::query()
            ->where('type', $type)
            ->when($parentId === null, fn (Builder $query): Builder => $query->whereNull('parent_id'), fn (Builder $query): Builder => $query->where('parent_id', $parentId));
    }

    private function address(Content $content): ?string
    {
        $path = Paths::current('content', (string) $content->id);

        return $path === null ? null : Addresses::toUrl($path, (string) $content->type);
    }
}
