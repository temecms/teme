<?php

/**
 * Shows an item's outside pictures from the library, once they are copied
 * there (issue 587): its live revision and its working one each get a new
 * revision with the same words, dates and author, and whatever waits on the
 * old one, a schedule or a review, waits on the new. Nothing is written
 * while somebody has unsaved work on the item, which the new revision would
 * put behind.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations;

use App\Domain\Cache\Footprints;
use App\Domain\Cards\OutsidePictures;
use App\Domain\Contents\ContentCounts;
use App\Domain\Contents\ContentState;
use App\Domain\Contents\LinkProjection;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentAutosave;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\UseLibraryPicturesInput;
use App\Domain\Contents\PendingRevision;
use App\Domain\Media\MediaProjection;
use App\Domain\Media\Models\Media;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class UseLibraryPictures extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var UseLibraryPicturesInput $input */
        $user = User::find($input->actorId());

        if ($user === null || ! Gate::forUser($user)->allows('update', Content::query()->findOrFail($input->contentId))) {
            throw new AuthorizationException('Not permitted to edit this content.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var UseLibraryPicturesInput $input */
        $ids = array_values(array_unique($input->library));

        if (Media::query()->whereKey($ids)->where('kind', 'image')->count() !== count($ids)) {
            throw ValidationException::withMessages(['library' => 'A picture is no longer in the media library.']);
        }
    }

    /**
     * @return array<string, string>|null the new revision by the one it replaces, [] when none
     *                                    showed these pictures; null while somebody has unsaved work on it
     */
    protected function perform(OperationInput $input): ?array
    {
        /** @var UseLibraryPicturesInput $input */
        $content = Content::query()->lockForUpdate()->findOrFail($input->contentId);
        $working = (string) $content->working_revision_id;
        $live = $content->published_revision_id === null ? null : (string) $content->published_revision_id;

        if (ContentAutosave::query()->where('content_id', $content->id)->where('based_on_revision_id', $working)->exists()) {
            return null;
        }

        $before = ContentState::of($content);
        // What the public saw of it, read under the lock (I-263).
        $shown = Footprints::content($content);
        $moved = [];

        // The live one first, so the working one stays the newest.
        foreach (array_unique(array_filter([$live, $working])) as $id) {
            $was = ContentRevision::query()->findOrFail($id);
            $document = OutsidePictures::swap((array) $was->document, $input->library);

            // Loosely: JSONB gives a document's keys back in its own order.
            if ($document == $was->document) {
                continue;
            }

            $moved[$id] = (string) ContentRevision::query()->create([
                ...$was->only(['content_id', 'plain_text', 'word_count', 'fields', 'terms', 'title', 'author_id', 'origin', 'via', 'source_revision_id']),
                'document' => $document,
                'kind' => 'save',
                // The same words: the item's dates stay what they were.
                'created_at' => $was->created_at,
            ])->id;
        }

        if ($moved === []) {
            return [];
        }

        $content->timestamps = false;
        $content->forceFill([
            'working_revision_id' => $moved[$working] ?? $working,
            'published_revision_id' => $live === null ? null : ($moved[$live] ?? $live),
        ])->save();
        $content->timestamps = true;

        foreach ($moved as $from => $to) {
            PendingRevision::follow($content, (string) $from, $to, $input->actorId());
        }

        ContentCounts::apply($before, ContentState::of($content));
        MediaProjection::sync($content, $input->actorId());
        LinkProjection::sync($content);

        $content->refresh();
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::CONTENT, (string) $content->id, [...$shown, ...Footprints::content($content)]));

        return $moved;
    }
}
