<?php

/**
 * Reads the hierarchy of a nesting taxonomy, such as categories, which is
 * stored as an adjacency list: one recursive query answers "this term and
 * everything under it".
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Taxonomy\Queries;

use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Support\Facades\DB;

final class TermTree
{
    /**
     * Whether the taxonomy's terms nest, and so have paths to show; false for
     * a taxonomy nobody registered.
     */
    public function nests(string $taxonomy): bool
    {
        $taxonomies = app(TaxonomyRegistry::class);

        return $taxonomies->has($taxonomy) && $taxonomies->get($taxonomy)->hierarchical;
    }

    /**
     * The term and every descendant of it.
     *
     * @return list<string>
     */
    public function descendantIds(string $termId): array
    {
        /** @var list<string> */
        return array_map(fn (object $row): string => $row->id, DB::select(<<<'SQL'
            WITH RECURSIVE tree AS (
                SELECT id FROM terms WHERE id = ?
                -- UNION, not UNION ALL: a term reached twice ends the walk.
                UNION
                SELECT t.id FROM terms t JOIN tree ON t.parent_id = tree.id
            )
            SELECT id FROM tree
            SQL, [$termId]));
    }

    /**
     * The terms whose items this term's page lists: itself and, where its
     * taxonomy nests, every descendant (issue 1891).
     *
     * @return list<string>
     *
     * @since 4.12.5
     */
    public function within(string $taxonomy, string $termId): array
    {
        // A term just deleted has no row, and lists nothing.
        return $this->nests($taxonomy) ? ($this->descendantIds($termId) ?: [$termId]) : [$termId];
    }

    /**
     * What within() gives for each of these terms of one taxonomy, by term ID, in one statement.
     *
     * @param  list<string>  $termIds
     *
     * @return array<string, list<string>>
     *
     * @since 5.0.0
     */
    public function withinEach(string $taxonomy, array $termIds): array
    {
        $within = array_map(fn (string $id): array => [$id], array_combine($termIds, $termIds));

        if ($termIds === [] || ! $this->nests($taxonomy)) {
            return $within;
        }

        foreach (DB::select(<<<'SQL'
            WITH RECURSIVE tree AS (
                SELECT id AS root_id, id FROM terms WHERE id = ANY(?::bpchar[])
                -- UNION, not UNION ALL: a term reached twice ends the walk.
                UNION
                SELECT tree.root_id, t.id FROM terms t JOIN tree ON t.parent_id = tree.id
            )
            SELECT root_id, id FROM tree WHERE id <> root_id
            SQL, ['{'.implode(',', $termIds).'}']) as $row) {
            $within[(string) $row->root_id][] = (string) $row->id;
        }

        return $within;
    }

    /**
     * Every ancestor of each of these terms, keyed by the term's ID; a term
     * with none isn't there. The nearest comes first. One statement.
     *
     * @param  list<string>  $termIds
     *
     * @return array<string, list<string>>
     *
     * @since 4.12.5
     */
    public function ancestorIds(array $termIds): array
    {
        if ($termIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($termIds), '?'));
        $ancestors = [];

        foreach (DB::select(<<<SQL
            WITH RECURSIVE up AS (
                SELECT id AS start_id, parent_id FROM terms WHERE id IN ({$placeholders}) AND parent_id IS NOT NULL
                UNION ALL
                SELECT up.start_id, t.parent_id
                -- LIMIT 1 as in paths(): each step is one primary-key lookup.
                FROM up CROSS JOIN LATERAL (SELECT parent_id FROM terms WHERE terms.id = up.parent_id LIMIT 1) t
                WHERE t.parent_id IS NOT NULL
            -- A term reached twice ends the walk, and the trail walked gives the order.
            ) CYCLE start_id, parent_id SET looped USING trail
            SELECT start_id, parent_id FROM up WHERE NOT looped ORDER BY cardinality(trail)
            SQL, $termIds) as $row) {
            $ancestors[(string) $row->start_id][] = (string) $row->parent_id;
        }

        return $ancestors;
    }

    /**
     * Each term's name with its ancestors, as "Parent › Child", for display.
     *
     * @param  list<string>  $termIds
     *
     * @return array<string, string>
     */
    public function paths(array $termIds): array
    {
        if ($termIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($termIds), '?'));
        $rows = DB::select(<<<SQL
            WITH RECURSIVE up AS (
                SELECT id AS start_id, id, parent_id, name, 0 AS depth FROM terms WHERE id IN ({$placeholders})
                UNION ALL
                SELECT up.start_id, t.id, t.parent_id, t.name, up.depth + 1
                FROM up CROSS JOIN LATERAL (
                    -- LIMIT 1 stops PostgreSQL flattening this into a hash
                    -- join over every term; each step is then one
                    -- primary-key lookup. 22 ms to 0.8 ms at 52,000 terms.
                    SELECT id, parent_id, name FROM terms WHERE terms.id = up.parent_id LIMIT 1
                ) t
            )
            SELECT start_id, string_agg(name, ' › ' ORDER BY depth DESC) AS path FROM up GROUP BY start_id
            SQL, $termIds);

        $paths = [];

        foreach ($rows as $row) {
            $paths[(string) $row->start_id] = (string) $row->path;
        }

        return $paths;
    }
}
