<?php

/**
 * The items one may be put under (issue 57), for the editor's and Quick
 * edit's Under: of its type and language, not in the trash, never itself or
 * one beneath it, by title, found by the words in it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Addresses\Addresses;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Tree\ContentTree;
use App\Domain\Contents\Visibility;
use Illuminate\Support\Facades\DB;

final readonly class ParentChoices
{
    /** The most offered at a time; more words find the rest. */
    public const int MOST = 50;

    public function __construct(private ContentTree $tree) {}

    /**
     * The item this one sits under now, or null at the top level.
     *
     * @return array{id: string, title: string}|null
     */
    public function chosen(string $contentId): ?array
    {
        $parent = DB::table('contents')
            ->join('contents as parents', 'parents.id', '=', 'contents.parent_id')
            ->where('contents.id', $contentId)
            ->first(['parents.id', 'parents.title']);

        return $parent === null ? null : ['id' => (string) $parent->id, 'title' => (string) $parent->title];
    }

    /**
     * The first MOST by title whose title has every word of the search, each
     * with its address when readers can open it, and whether there are more.
     *
     * @return array{choices: list<array{id: string, title: string, address: string|null}>, more: bool}
     */
    public function for(string $contentId, string $search): array
    {
        $item = Content::query()->findOrFail($contentId, ['id', 'type', 'language']);
        $query = DB::table('contents')
            ->leftJoin('paths', function ($join): void {
                $join->on('paths.target_id', '=', 'contents.id')
                    ->where('paths.target_type', 'content')
                    ->where('paths.is_current', true);
            })
            ->where('contents.type', $item->type)
            ->whereNull('contents.deleted_at')
            ->whereNotIn('contents.id', [(string) $item->id, ...array_map(fn (object $row): string => $row->id, $this->tree->descendants((string) $item->id))]);

        $item->language === null ? $query->whereNull('contents.language') : $query->where('contents.language', $item->language);

        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where('contents.title', 'ilike', '%'.addcslashes($word, '%_\\').'%');
        }

        $rows = $query
            ->orderByRaw('lower(contents.title)')
            ->orderBy('contents.id')
            ->limit(self::MOST + 1)
            ->get(['contents.id', 'contents.title', 'contents.status', 'contents.visibility', 'paths.path']);

        return [
            'choices' => array_values($rows->take(self::MOST)->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'title' => (string) $row->title,
                'address' => $row->path !== null && $row->status === 'published' && $row->visibility !== Visibility::Private->value
                    ? Addresses::toUrl((string) $row->path, (string) $item->type)
                    : null,
            ])->all()),
            'more' => $rows->count() > self::MOST,
        ];
    }
}
