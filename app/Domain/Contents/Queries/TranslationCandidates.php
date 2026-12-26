<?php

/**
 * The items the editor's "Link a different post…" offers as an item's
 * version in one language (docs/proposals/multilingual-screens.md): live
 * items of its type in that language, outside its group, that the person
 * may change, found by title. It reads only; LinkTranslations links.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Languages\SiteLanguages;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TranslationCandidates
{
    /**
     * Up to $limit items, most recently changed first, each with its ID,
     * title and status; none for a language the site doesn't have; null
     * when the item is gone or the person may not change it.
     *
     * @return list<array{id: string, title: string, status: string}>|null
     */
    public static function search(string $contentId, string $language, string $query, string $viewerId, int $limit = 10): ?array
    {
        $content = Content::query()->find($contentId);
        $viewer = User::query()->find($viewerId);

        if ($content === null || $viewer === null || ! Gate::forUser($viewer)->allows('update', $content)) {
            return null;
        }

        $languages = app(SiteLanguages::class);

        if (! $languages->has($language)) {
            return [];
        }

        $stored = $languages->stored($language);
        $needle = trim($query);
        // The languages this item and its versions are in, but for the one asked for, whose version is replaced.
        $held = Content::query()
            ->where(fn ($group) => $content->translation_group === null ? $group->whereKey($content->id) : $group->where('translation_group', $content->translation_group))
            ->pluck('language')->map(fn (mixed $tag): string => (string) $tag)->reject(fn (string $tag): bool => $tag === (string) $stored)->unique()->values()->all();
        // ContentPolicy::update as SQL (ContentAbilities), so a person who may change few items still gets every match.
        [$canEdit, $bindings] = ContentAbilities::forUser($viewer, $content->type)->canEditSql('author_id', (int) $viewer->id);

        return Content::query()
            ->where('type', $content->type)
            ->whereKeyNot($content->id)
            ->whereRaw("({$canEdit})", $bindings)
            ->when($stored === null, fn ($builder) => $builder->whereNull('language'), fn ($builder) => $builder->where('language', $stored))
            ->when($content->translation_group !== null, fn ($builder) => $builder->where(fn ($inner) => $inner->whereNull('translation_group')->orWhere('translation_group', '<>', $content->translation_group)))
            // One with a version of its own in a language this item has can't join it (issue 1532).
            ->when($held !== [], fn ($builder) => $builder->whereNotExists(fn ($other) => $other->from('contents as version')
                ->whereColumn('version.translation_group', 'contents.translation_group')
                ->whereColumn('version.id', '<>', 'contents.id')
                ->whereNull('version.deleted_at')
                ->whereIn(DB::raw("coalesce(version.language, '')"), $held)))
            ->when($needle !== '', fn ($builder) => $builder->where('title', 'ilike', '%'.addcslashes($needle, '%_\\').'%'))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Content $item): array => ['id' => (string) $item->id, 'title' => (string) $item->title, 'status' => (string) $item->status])
            ->values()
            ->all();
    }
}
