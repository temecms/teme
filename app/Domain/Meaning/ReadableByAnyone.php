<?php

/**
 * The one rule for what Teme sends to the AI provider in the background
 * (issue 948): an item a visitor who isn't signed in can read now. It is
 * live and published, with a published revision, public with no password,
 * and dated now or earlier. The PHP test and the SQL say the same thing,
 * and a test holds them to it on a table of cases.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Visibility;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;

/**
 * Says whether an item is readable by anyone now, as PHP and as SQL.
 */
final class ReadableByAnyone
{
    /**
     * Returns whether a visitor who isn't signed in can read the item at a
     * time, now by default.
     */
    public static function item(Content $content, ?DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return ! $content->trashed()
            && $content->status === 'published'
            && $content->published_revision_id !== null
            && $content->visibility === Visibility::Public
            && $content->published_at !== null
            && $content->published_at <= $at;
    }

    /**
     * Returns the SQL condition over the contents table under a name, with
     * one binding: the time, as `bindings()` gives it.
     */
    public static function sql(string $table = 'contents'): string
    {
        return "{$table}.status = 'published' AND {$table}.deleted_at IS NULL AND {$table}.published_revision_id IS NOT NULL"
            ." AND {$table}.visibility = 'public' AND {$table}.published_at <= ?";
    }

    /**
     * Returns the binding the SQL condition takes: the time, now by default.
     *
     * @return list<string>
     */
    public static function bindings(?DateTimeInterface $at = null): array
    {
        return [($at ?? now())->format('Y-m-d H:i:s.uP')];
    }

    /**
     * Narrows a query of the contents table, under a name, to what anyone
     * can read at a time, now by default.
     */
    public static function narrow(Builder $query, string $table = 'contents', ?DateTimeInterface $at = null): Builder
    {
        return $query->whereRaw('('.self::sql($table).')', self::bindings($at));
    }
}
