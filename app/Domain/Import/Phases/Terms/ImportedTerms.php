<?php

/**
 * What an import's map says of Teme's terms: which Teme term a WordPress
 * term became, found by WordPress's own term ID, whether a source made a
 * given term, and which terms have a parent on WordPress (I-397).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Terms;

use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Taxonomy\Models\Term;

final readonly class ImportedTerms
{
    /**
     * The Teme term this source made of WordPress's term $termId in the
     * WordPress taxonomy $taxonomy (category), or null when it made none.
     */
    public function byWordPressTerm(string $sourceId, string $taxonomy, int $termId): ?string
    {
        $id = ImportMapEntry::query()
            ->where('source_id', $sourceId)
            ->where('object_type', 'term')
            ->whereNotNull('teme_id')
            ->whereRaw('facts @> ?::jsonb', [json_encode(['term_id' => $termId, 'taxonomy' => $taxonomy], JSON_THROW_ON_ERROR)])
            ->value('teme_id');

        return $id === null ? null : (string) $id;
    }

    /**
     * The WordPress ID of the map row an import from this source's export
     * file made of a term with these facts, or null when it made none.
     *
     * @param  array<string, int|string>  $facts
     *
     * @since 1.4.0
     */
    public function fromFile(string $sourceId, array $facts): ?string
    {
        $id = ImportMapEntry::query()
            ->where('source_id', $sourceId)
            ->where('object_type', 'term')
            ->whereRaw("jsonb_exists(facts, 'file_term_id')")
            ->whereRaw('facts @> ?::jsonb', [json_encode($facts, JSON_THROW_ON_ERROR)])
            ->orderBy('object_id')
            ->value('object_id');

        return $id === null ? null : (string) $id;
    }

    /**
     * Whether this source made the Teme term $termId.
     */
    public function madeBy(string $sourceId, string $termId): bool
    {
        return ImportMapEntry::query()
            ->where('teme_type', 'term')
            ->where('teme_id', $termId)
            ->where('source_id', $sourceId)
            ->where('object_type', 'term')
            ->exists();
    }

    /**
     * The parent the import last gave this term, null for the top level: the
     * one its map row keeps, or, for a row from a release that kept none,
     * the one WordPress had when the import last wrote it.
     *
     * @since 4.10.0
     */
    public function lastPlaced(ImportMapEntry $entry): ?string
    {
        $facts = $entry->facts;

        if (array_key_exists('placed', $facts)) {
            return is_string($facts['placed']) ? $facts['placed'] : null;
        }

        $parent = (int) ($facts['parent'] ?? 0);

        return $parent > 0 ? $this->byWordPressTerm((string) $entry->source_id, (string) ($facts['taxonomy'] ?? ''), $parent) : null;
    }

    /**
     * Whether a person moved this term in Teme since the import last placed
     * it (issue 1480). One at the top level that a release without the note
     * left there may be waiting for its parent, so it doesn't count.
     *
     * @since 4.10.0
     */
    public function movedHere(ImportMapEntry $entry, Term $term): bool
    {
        if ($term->parent_id === null && ! array_key_exists('placed', $entry->facts)) {
            return false;
        }

        return $term->parent_id !== $this->lastPlaced($entry);
    }

    /**
     * This source's terms that have a parent on WordPress, after the
     * term_taxonomy_id $afterId, in WordPress's order, by their ID there.
     *
     * @return list<int>
     */
    public function withParents(string $sourceId, int $afterId, int $limit): array
    {
        $after = (string) $afterId;

        return ImportMapEntry::query()
            ->where('source_id', $sourceId)
            ->where('object_type', 'term')
            ->whereNotNull('teme_id')
            ->whereRaw("jsonb_typeof(facts->'parent') = 'number' and facts->'parent' > '0'::jsonb")
            // Digits compared as text: the shorter number first, then by digit.
            ->whereRaw('(char_length(object_id), object_id) > (char_length(?::text), ?::text)', [$after, $after])
            ->orderByRaw('char_length(object_id), object_id')
            ->limit($limit)
            ->pluck('object_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
