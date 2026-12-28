<?php

/**
 * The articles an internal link can point at, found by title or by address,
 * for links, menus and redirects. A link stores the article's ID (rule 9), so a draft may be
 * linked: it renders as plain text until it is published. Only items of
 * public types are offered: a region has no page to link to.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LinkTargets
{
    /** The fewest articles each type may give when every type has its own share. */
    private const int SHARE = 5;

    /**
     * As search(), with a share of the list for each type, so a type changed
     * often never leaves the others out (issue 1886). In the order of $types,
     * or of the site's public types when none are named.
     *
     * @param  list<string>  $types
     *
     * @return list<array{id: string, title: string, type: string, status: string, address?: bool}>
     */
    public static function ofEachType(string $query, int $limit = 10, array $types = [], ?User $person = null): array
    {
        $public = self::publicTypes();
        $asked = $types === [] ? $public : array_values(array_intersect(array_unique($types), $public));
        $share = max(self::SHARE, intdiv($limit, max(1, count($asked))));

        return array_merge(...array_map(fn (string $type): array => self::search($query, $share, [$type], $person), $asked));
    }

    /**
     * Up to $limit live articles whose title contains $query, most recently
     * changed first; the most recent ones when $query is empty. With $types,
     * only articles of those types, so the ones asked for fill the list
     * (issue 1655). When $query is an address of this site, the article it
     * belongs to comes first, marked `address` (issue 1862), unless it is
     * unpublished and $person may not edit it.
     *
     * @param  list<string>  $types
     *
     * @return list<array{id: string, title: string, type: string, status: string, address?: bool}>
     */
    public static function search(string $query, int $limit = 10, array $types = [], ?User $person = null): array
    {
        $needle = trim($query);
        $here = $needle === '' ? null : ItemAtAddress::find($needle, $person);
        $public = self::publicTypes();

        return array_values(DB::table('contents')
            ->whereNull('deleted_at')
            ->whereIn('type', $types === [] ? $public : array_values(array_intersect($public, $types)))
            ->when($needle !== '', fn (Builder $found): Builder => $found->where(fn (Builder $either): Builder => $either
                ->where('title', 'ilike', '%'.addcslashes($needle, '%_\\').'%')
                ->when($here !== null, fn (Builder $at): Builder => $at->orWhere('id', $here))))
            ->when($here !== null, fn (Builder $found): Builder => $found->orderByRaw('id = ? desc', [$here]))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'title', 'type', 'status'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'title' => (string) $row->title,
                'type' => (string) $row->type,
                'status' => (string) $row->status,
                ...((string) $row->id === $here ? ['address' => true] : []),
            ])
            ->all());
    }

    /**
     * Only a type with pages can be linked to; a region's link could never be drawn.
     *
     * @return list<string>
     */
    private static function publicTypes(): array
    {
        return array_values(array_map(
            fn (ContentType $type): string => $type->key,
            array_filter(app(ContentTypeRegistry::class)->all(), fn (ContentType $type): bool => $type->public),
        ));
    }
}
