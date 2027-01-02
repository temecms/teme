<?php

/**
 * The date a content list shows for an item, and so the one it is ordered,
 * filtered and counted by (issue 2119): when a live item was published, when
 * a scheduled one goes live, and for anything else its last change. An edit
 * leaves a live item in its place.
 *
 * @package Teme
 * @since   5.0.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Contents\Models\Content;

final class ContentDate
{
    /**
     * The date of an item not in the trash, as SQL over `contents`. The indexes contents_list_shown and
     * contents_list_author_shown hold this very expression: a change here needs new ones.
     */
    public const string SHOWN = <<<'SQL'
        (CASE contents.status WHEN 'published' THEN COALESCE(contents.published_at, contents.updated_at) WHEN 'scheduled' THEN COALESCE(contents.scheduled_for, contents.updated_at) ELSE contents.updated_at END)
        SQL;

    /**
     * The same date of one item, in the trash its last change.
     */
    public static function of(Content $content): mixed
    {
        if ($content->trashed()) {
            return $content->updated_at;
        }

        return match ($content->status) {
            'published' => $content->published_at,
            'scheduled' => $content->scheduled_for,
            default => null,
        } ?? $content->updated_at;
    }
}
