<?php

/**
 * Which WordPress post statuses Teme has no word for but still brings, as
 * drafts (issue 967): the ones a plugin such as an editorial workflow adds.
 * Trash keeps its own handling, and auto-drafts, revisions, attachments and
 * WooCommerce order statuses are never content.
 *
 * @package Teme
 * @since   1.19.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import;

final class OtherStatuses
{
    /** The statuses Teme has a word for, trash, and the ones that are never content. */
    private const array NOT_OTHER = ['publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit'];

    /** The most names the plan lists before it says "and others". */
    public const int NAMED = 3;

    /**
     * Returns whether an item in this WordPress status comes across as a draft.
     */
    public static function comes(string $status): bool
    {
        return $status !== '' && ! in_array($status, self::NOT_OTHER, true) && ! str_starts_with($status, 'wc-');
    }

    /**
     * Returns the status as people read it: "pitch" as "Pitch", "in-progress" as "In progress".
     */
    public static function name(string $status): string
    {
        $words = trim((string) preg_replace('/[\s_-]+/u', ' ', $status));

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }
}
