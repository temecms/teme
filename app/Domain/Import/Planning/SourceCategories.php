<?php

/**
 * The old site's categories as the plan lists them to choose from (issue
 * 1325): each with its name, its depth under its parents and how many posts
 * it holds itself. Read once and kept, as the site's analysis is.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

use App\Domain\Import\File\ItemRows;
use App\Domain\Import\Phases\Terms\WordPressText;
use App\Domain\Import\Queries\ImportSources;
use App\Domain\Import\Source\SourceReaders;
use App\Domain\Import\Source\SourceRefused;
use App\Domain\Support\Network\AddressRefused;
use App\Domain\Types\CoreTypes;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type Category array{slug: string, name: string, depth: int, count: int}
 */
final readonly class SourceCategories
{
    /** The deepest a category is drawn. */
    private const int DEEPEST = 6;

    public function __construct(private ImportSources $sources, private SourceReaders $readers, private Repository $cache) {}

    /**
     * Returns the source's categories, each under its parent, by name; none
     * when the site has fewer than two, or can't be read now.
     *
     * @return list<Category>
     */
    public function of(string $sourceId): array
    {
        $source = $this->sources->find($sourceId);

        if ($source === null) {
            return [];
        }

        $file = $this->readers->fileOf($source);
        // A file never changes; a live site is read again when it is analyzed again.
        $key = $file === null ? self::key($sourceId) : 'import.categories.file.'.$file->id;
        $kept = $this->cache->get($key);

        if (is_array($kept)) {
            /** @var list<Category> $kept */
            return $kept;
        }

        try {
            $terms = $this->terms($sourceId);
        } catch (SourceRefused|AddressRefused) {
            return [];
        }

        if ($file !== null) {
            $counts = self::countsIn((string) $file->id);
            $terms = array_map(fn (array $term): array => [...$term, 'count' => $counts[$term['file']] ?? 0], $terms);
        }

        $categories = count($terms) < 2 ? [] : self::tree($terms);
        $this->cache->put($key, $categories, ImportAnalysis::KEEP_SECONDS);

        return $categories;
    }

    /**
     * Forgets a live site's kept list, as analyzing it again does.
     */
    public function forget(string $sourceId): void
    {
        $this->cache->forget(self::key($sourceId));
    }

    private static function key(string $sourceId): string
    {
        return 'import.categories.'.$sourceId;
    }

    /**
     * @return list<array{term: int, file: int, parent: int, slug: string, name: string, count: int}>
     */
    private function terms(string $sourceId): array
    {
        $source = $this->sources->find($sourceId);

        if ($source === null) {
            return [];
        }

        $reader = $this->readers->forSource($source);
        $terms = [];
        $after = 0;

        do {
            $page = $reader->page('terms', [], $after, 500);

            foreach ($page->items as $item) {
                if (isset($item['error']) || ($item['taxonomy'] ?? null) !== CoreTypes::CATEGORY || (string) ($item['slug'] ?? '') === '') {
                    continue;
                }

                $terms[] = [
                    'term' => (int) ($item['term_id'] ?? 0),
                    'file' => (int) ($item['file_term_id'] ?? 0),
                    'parent' => (int) ($item['parent'] ?? 0),
                    'slug' => (string) $item['slug'],
                    'name' => mb_substr(WordPressText::decoded($item['name'] ?? ''), 0, 200),
                    'count' => max(0, (int) ($item['count'] ?? 0)),
                ];
            }

            $after = $page->nextAfterId;
        } while ($after !== null);

        return $terms;
    }

    /**
     * How many posts of an export file each category holds, by the file's own number for it.
     *
     * @return array<int, int>
     */
    private static function countsIn(string $fileId): array
    {
        return DB::table('import_file_rows')
            ->crossJoin(DB::raw("LATERAL jsonb_array_elements_text(CASE WHEN jsonb_typeof(payload #> '{terms,category}') = 'array' THEN payload #> '{terms,category}' ELSE '[]'::jsonb END) AS filed(id)"))
            ->where('file_id', $fileId)->where('list', ItemRows::CONTENT)
            ->whereRaw("payload->>'type' = ?", [CoreTypes::POST])
            ->groupBy('filed.id')
            ->selectRaw('filed.id, count(*) as posts')
            ->pluck('posts', 'id')
            ->mapWithKeys(fn (mixed $posts, mixed $id): array => [(int) $id => (int) $posts])
            ->all();
    }

    /**
     * The categories in the order a reader expects: by name, each followed
     * by those under it.
     *
     * @param  list<array{term: int, file: int, parent: int, slug: string, name: string, count: int}>  $terms
     *
     * @return list<Category>
     */
    private static function tree(array $terms): array
    {
        usort($terms, fn (array $one, array $other): int => strnatcasecmp($one['name'], $other['name']) ?: strcmp($one['slug'], $other['slug']));
        $known = array_fill_keys(array_column($terms, 'term'), true);
        $under = [];

        foreach ($terms as $term) {
            // One whose parent isn't listed, or is itself, stands at the top.
            $under[isset($known[$term['parent']]) && $term['parent'] !== $term['term'] ? $term['parent'] : 0][] = $term;
        }

        $listed = [];
        $seen = [];
        $add = function (int $parent, int $depth) use (&$add, &$listed, &$seen, $under): void {
            foreach ($under[$parent] ?? [] as $term) {
                if (isset($seen[$term['slug']])) {
                    continue;
                }

                $seen[$term['slug']] = true;
                $listed[] = ['slug' => $term['slug'], 'name' => $term['name'], 'depth' => min($depth, self::DEEPEST), 'count' => $term['count']];
                $add($term['term'], $depth + 1);
            }
        };
        $add(0, 0);

        // Two that name each other as parent hang under nothing: they are listed all the same.
        foreach ($terms as $term) {
            if (! isset($seen[$term['slug']])) {
                $listed[] = ['slug' => $term['slug'], 'name' => $term['name'], 'depth' => 0, 'count' => $term['count']];
            }
        }

        return $listed;
    }
}
