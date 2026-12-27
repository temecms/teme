<?php

/**
 * Teme SEO's index of the site's items and the links between them, in its
 * own tables `seo_items` and `seo_links`. The only class that reads or
 * writes them, so a Laravel upgrade touches one place.
 *
 * @package teme/seo
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Storage;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ItemRef;
use Teme\Seo\Checks\BuiltInChecks;

final class ItemIndex
{
    /** How many items one read of the whole index takes at a time. */
    private const int CHUNK = 5000;

    /**
     * Records what a hook or a page of items says of an item, keeping what
     * was read from its body, and marks it to be read again when asked.
     */
    public function remember(ItemRef $item, bool $trashed = false, bool $stale = true): void
    {
        $now = new DateTimeImmutable;
        $values = [
            'type' => $item->type,
            'language' => $item->language,
            'title' => $item->title,
            'status' => $item->status,
            'indexable' => $item->indexable && $item->status === 'published',
            'trashed' => $trashed,
            'updated_at' => $now,
        ];

        if ($stale) {
            $values['stale'] = true;
        }

        DB::table('seo_items')->upsert([['id' => $item->id, ...$values]], ['id'], array_keys($values));
    }

    /**
     * Records what was read from an item's working revision, and the items
     * its body links to, replacing what was there.
     *
     * @param  array{keyword: string, keyword_key: string, keyword_state: string, seo_title: string, meta_description: string, has_excerpt: bool, has_featured_image: bool, words: int, images_missing_alt: int}  $read
     * @param  array<string, int>  $links  occurrences by target ID
     */
    public function record(ItemRef $item, array $read, array $links, int $thinWords = 300): void
    {
        DB::transaction(function () use ($item, $read, $links, $thinWords): void {
            $this->remember($item, stale: false);

            DB::table('seo_items')->where('id', $item->id)->update([
                ...$read,
                'links_out' => count(array_diff_key($links, [$item->id => true])),
                'stale' => false,
                'indexed_at' => new DateTimeImmutable,
            ]);

            DB::table('seo_links')->where('source_id', $item->id)->delete();

            $rows = [];

            foreach ($links as $target => $occurrences) {
                $rows[] = ['source_id' => $item->id, 'target_id' => $target, 'occurrences' => min($occurrences, 65_535)];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('seo_links')->insert($chunk);
            }

            // This item and what it links to: their orphaned / broken state may have changed.
            $this->refreshProblemsFor([$item->id, ...array_keys($links)], $thinWords);
        });
    }

    /**
     * Stores every published item's failing checks from the index, so the
     * Audit page can read them without working the checks out on each view.
     */
    public function refreshProblems(int $thinWords): void
    {
        $this->refreshProblemsFor([], $thinWords);
    }

    /**
     * Stores failing checks for these items, or every published item when
     * $ids is empty. Featured image is kept in `problems` for its filter,
     * but left out of `problem_count`.
     *
     * @param  list<string>  $ids
     */
    public function refreshProblemsFor(array $ids, int $thinWords): void
    {
        $parts = [];
        $counts = [];
        $bindings = [];

        foreach (BuiltInChecks::conditions() as $id => $condition) {
            $json = "'[\"".str_replace("'", "''", $id)."\"]'::jsonb";
            $parts[] = "(case when {$condition} then {$json} else '[]'::jsonb end)";

            if ($id !== 'no-featured-image') {
                $counts[] = "(case when {$condition} then 1 else 0 end)";
            }

            if ($id === 'thin') {
                // One binding for problems, one for the counted sum.
                $bindings[] = $thinWords;
                $bindings[] = $thinWords;
            }
        }

        $sql = 'update seo_items as i set problems = '.implode(' || ', $parts).', problem_count = '.implode(' + ', $counts).' where '.BuiltInChecks::published('i');

        if ($ids !== []) {
            $sql .= ' and i.id in ('.implode(', ', array_fill(0, count($ids), '?')).')';
            $bindings = [...$bindings, ...$ids];
        }

        DB::update($sql, $bindings);
    }

    /**
     * Forgets an item deleted for good, and the links it made.
     */
    public function forget(string $itemId): void
    {
        DB::transaction(function () use ($itemId): void {
            DB::table('seo_links')->where('source_id', $itemId)->delete();
            DB::table('seo_items')->where('id', $itemId)->delete();
        });
    }

    /**
     * Marks or unmarks an item as cornerstone content. Returns false when
     * the index doesn't know the item.
     */
    public function markCornerstone(string $itemId, bool $cornerstone): bool
    {
        return DB::table('seo_items')->where('id', $itemId)->update(['cornerstone' => $cornerstone]) > 0;
    }

    /**
     * Returns whether the item is marked as cornerstone content.
     */
    public function isCornerstone(string $itemId): bool
    {
        return (bool) DB::table('seo_items')->where('id', $itemId)->value('cornerstone');
    }

    /**
     * Returns whether the index knows the item and has read its body.
     */
    public function isRead(string $itemId): bool
    {
        return DB::table('seo_items')->where('id', $itemId)->where('stale', false)->exists();
    }

    /**
     * Returns whether the index holds any published item yet.
     */
    public function hasPublished(): bool
    {
        return DB::table('seo_items')->where('status', 'published')->exists();
    }

    /**
     * Returns the IDs of every item the index holds as published, but for
     * those in the trash, which can't be read and may be restored (issue 1735).
     *
     * @return list<string>
     */
    public function publishedIds(): array
    {
        return array_map(strval(...), DB::table('seo_items')->where('status', 'published')->where('trashed', false)->orderBy('id')->pluck('id')->all());
    }

    /**
     * Returns up to $limit IDs of items still to be read, oldest change first.
     *
     * @return list<string>
     */
    public function staleIds(int $limit): array
    {
        return array_map(strval(...), DB::table('seo_items')->where('stale', true)->where('trashed', false)->orderBy('updated_at')->limit($limit)->pluck('id')->all());
    }

    /**
     * Returns how many published items link to each of these items, the item
     * itself left out, by ID; an item no published item links to is 0.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, int>
     */
    public function linksIn(array $itemIds): array
    {
        $counts = array_fill_keys($itemIds, 0);
        $rows = DB::table('seo_links as l')
            ->join('seo_items as s', 's.id', '=', 'l.source_id')
            ->whereIn('l.target_id', $itemIds)
            ->whereColumn('l.source_id', '<>', 'l.target_id')
            ->whereRaw(BuiltInChecks::published('s'))
            ->groupBy('l.target_id')
            ->selectRaw('l.target_id, count(*) as links')
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->target_id] = (int) $row->links;
        }

        return $counts;
    }

    /**
     * Returns how many other items each of these items links to, by ID; an
     * item the index hasn't read is left out.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, int>
     */
    public function linksOut(array $itemIds): array
    {
        $counts = [];

        foreach (DB::table('seo_items')->whereIn('id', $itemIds)->where('stale', false)->get(['id', 'links_out']) as $row) {
            $counts[(string) $row->id] = (int) $row->links_out;
        }

        return $counts;
    }

    /**
     * Returns the IDs of the items this item links to.
     *
     * @return list<string>
     */
    public function linkedFrom(string $itemId): array
    {
        return array_map(strval(...), DB::table('seo_links')->where('source_id', $itemId)->pluck('target_id')->all());
    }

    /**
     * Returns the published items search engines may list whose title shares
     * a word with this text, the item itself left out: up to $most, cornerstone
     * items first, then those sharing the most words. Every item is looked at,
     * however large the site.
     *
     * @return list<array{id: string, title: string, cornerstone: bool, linksIn: int}>
     */
    public function linkTargets(string $exceptId, string $language, string $text, int $most = 1000): array
    {
        $words = array_fill_keys(self::words($text), true);
        $found = [];
        $after = '';

        do {
            $rows = DB::table('seo_items as i')
                ->whereRaw(BuiltInChecks::published('i'))
                ->where('i.indexable', true)
                ->where('i.id', '<>', $exceptId)
                ->where('i.id', '>', $after)
                ->when($language !== '', fn (Builder $query) => $query->where('i.language', $language))
                ->orderBy('i.id')
                ->limit(self::CHUNK)
                ->get(['i.id', 'i.title', 'i.cornerstone']);

            foreach ($rows as $row) {
                $after = (string) $row->id;
                $shared = count(array_filter(self::words((string) $row->title), fn (string $word): bool => isset($words[$word])));

                if ($shared > 0) {
                    $found[] = ['id' => $after, 'title' => (string) $row->title, 'cornerstone' => (bool) $row->cornerstone, 'shared' => $shared];
                }
            }

            usort($found, fn (array $one, array $other): int => [$other['cornerstone'], $other['shared'], $one['id']] <=> [$one['cornerstone'], $one['shared'], $other['id']]);
            $found = array_slice($found, 0, $most);
        } while (count($rows) === self::CHUNK);

        $linksIn = $this->linksIn(array_column($found, 'id'));

        return array_map(fn (array $item): array => [
            'id' => $item['id'],
            'title' => $item['title'],
            'cornerstone' => $item['cornerstone'],
            'linksIn' => $linksIn[$item['id']] ?? 0,
        ], $found);
    }

    /**
     * The distinct words of four letters or more, in lower case, a word with
     * a hyphen or an apostrophe both whole and in its parts.
     *
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $lower = mb_strtolower($text);
        $words = [
            ...(preg_split('/[^\p{L}\p{N}\p{M}\'’-]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: []),
            ...(preg_split('/[^\p{L}\p{N}\p{M}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: []),
        ];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 4)));
    }

    /**
     * Returns each item's target keyword by its ID, empty when it has none;
     * an item the index hasn't read is left out.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, string>
     */
    public function keywords(array $itemIds): array
    {
        $keywords = [];

        foreach (DB::table('seo_items')->whereIn('id', $itemIds)->whereNotNull('indexed_at')->get(['id', 'keyword']) as $row) {
            $keywords[(string) $row->id] = (string) $row->keyword;
        }

        return $keywords;
    }

    /**
     * Keeps the other keywords an import brought for an item, which nothing shows yet.
     *
     * @param  list<string>  $keywords
     */
    public function keepOtherKeywords(string $itemId, array $keywords): void
    {
        DB::table('seo_items')->where('id', $itemId)->update(['other_keywords' => json_encode($keywords, JSON_THROW_ON_ERROR)]);
    }

    /**
     * Returns the title of another published item in this language with the
     * same target keyword, or null when there is none.
     */
    public function publishedWithKeyword(string $key, string $language, string $exceptId): ?string
    {
        $title = DB::table('seo_items as i')
            ->where('i.keyword_key', mb_substr($key, 0, 200))
            ->where('i.language', $language)
            ->where('i.id', '<>', $exceptId)
            ->whereRaw(BuiltInChecks::published('i'))
            ->orderBy('i.id')
            ->value('i.title');

        return is_string($title) ? $title : null;
    }

    /**
     * Returns the item's row, or null when the index doesn't know it.
     */
    public function find(string $itemId): ?object
    {
        return DB::table('seo_items')->where('id', $itemId)->first();
    }

    /**
     * Returns the IDs of these items that are published and on the site.
     *
     * @param  list<string>  $itemIds
     *
     * @return list<string>
     */
    public function published(array $itemIds): array
    {
        return array_map(strval(...), DB::table('seo_items as i')->whereIn('i.id', $itemIds)->whereRaw(BuiltInChecks::published('i'))->pluck('i.id')->all());
    }

    /**
     * A query over the index, aliased `i`, for the plugin's pages.
     */
    public function query(): Builder
    {
        return DB::table('seo_items as i');
    }
}
