<?php

/**
 * The articles whose current revision holds an imported plugin block of one
 * kind and name, found with a JSONB path query on the document, in
 * article-ID order so a run walks them once and can carry on from where it
 * stopped (issue 970). Items in the trash are left alone.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ImportedBlockHolders
{
    /** Every imported block of a document. */
    private const string ANY = 'strict $.** ? (@.type == "imported-block")';

    /** The nodes of a document that are this kind and name of imported block. */
    private const string PATH = 'strict $.** ? (@.type == "imported-block" && @.attrs.kind == $kind && @.attrs.name == $name)';

    /**
     * How many imported blocks of this kind and name the current revisions
     * hold, one for each block, not each article.
     */
    public static function blocks(string $kind, string $name): int
    {
        $row = DB::selectOne(
            'select coalesce(sum(jsonb_array_length(jsonb_path_query_array(r.document, ?::jsonpath, ?::jsonb))), 0) as blocks
             from contents c join content_revisions r on r.id = c.working_revision_id
             where c.deleted_at is null and jsonb_path_exists(r.document, ?::jsonpath, ?::jsonb)',
            [self::PATH, self::vars($kind, $name), self::PATH, self::vars($kind, $name)],
        );

        return (int) ($row->blocks ?? 0);
    }

    /**
     * Each kind and name held now, with how many blocks.
     *
     * @return list<array{kind: string, name: string, count: int}>
     */
    public static function counts(): array
    {
        $rows = DB::select(
            "select n -> 'attrs' ->> 'kind' as kind, n -> 'attrs' ->> 'name' as name, count(*) as count
             from contents c
             join content_revisions r on r.id = c.working_revision_id
             cross join lateral jsonb_path_query(r.document, ?::jsonpath) as n
             where c.deleted_at is null
             group by 1, 2
             order by 2, 1",
            [self::ANY],
        );

        return array_map(fn (object $row): array => ['kind' => (string) $row->kind, 'name' => (string) $row->name, 'count' => (int) $row->count], $rows);
    }

    /**
     * The next articles holding one, by ID, after the one given.
     *
     * @return list<string>
     */
    public static function ids(string $kind, string $name, ?string $after, int $limit): array
    {
        return self::holding($kind, $name)
            ->when($after !== null, fn (Builder $query): Builder => $query->where('c.id', '>', $after))
            ->orderBy('c.id')
            ->limit($limit)
            ->pluck('c.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
    }

    private static function holding(string $kind, string $name): Builder
    {
        return DB::table('contents as c')
            ->join('content_revisions as r', 'r.id', '=', 'c.working_revision_id')
            ->whereNull('c.deleted_at')
            ->whereRaw('jsonb_path_exists(r.document, ?::jsonpath, ?::jsonb)', [self::PATH, self::vars($kind, $name)]);
    }

    private static function vars(string $kind, string $name): string
    {
        return (string) json_encode(['kind' => $kind, 'name' => $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
