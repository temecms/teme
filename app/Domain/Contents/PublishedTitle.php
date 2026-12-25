<?php

/**
 * What readers see needs a title: without one the page's heading, its link
 * on every list, its feed entry and its share card are empty (issue 1217). A
 * draft may have none. An item already live without one may still be updated,
 * so an old site's items are never locked.
 *
 * @package Teme
 * @since   3.3.7
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use Illuminate\Validation\ValidationException;

final class PublishedTitle
{
    /**
     * Refuses a revision with no title that would go live, now or on a schedule.
     *
     * @throws ValidationException
     */
    public static function check(Content $content, string $revisionId): void
    {
        if (self::has($revisionId)) {
            return;
        }

        if ($content->status === 'published' && $content->published_revision_id !== null && ! self::has((string) $content->published_revision_id)) {
            return;
        }

        throw ValidationException::withMessages(['title' => __('Give it a title before you publish.')]);
    }

    private static function has(string $revisionId): bool
    {
        return trim((string) ContentRevision::query()->whereKey($revisionId)->value('title')) !== '';
    }
}
