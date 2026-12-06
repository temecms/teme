<?php

/**
 * Keeps the site's vectors in PostgreSQL with pgvector: the spaces, one row
 * per published item per space, and the nearest-neighbour reads. pgvector is
 * optional, so every caller asks available() first (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use DateTimeInterface;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearRequest;

interface EmbeddingStore
{
    /**
     * Returns whether the vector extension is installed and the tables exist.
     */
    public function available(): bool;

    /**
     * Creates the tables when the extension is installed and they don't exist
     * yet, under an advisory lock; does nothing otherwise. Safe to run again.
     */
    public function ensure(): void;

    /**
     * Returns the space reads use, or null when there is none.
     */
    public function activeSpace(): ?EmbeddingSpace;

    /**
     * Returns the space being built beside the active one, or null.
     */
    public function buildingSpace(): ?EmbeddingSpace;

    /**
     * Returns the space with this id, or null.
     */
    public function space(int $spaceId): ?EmbeddingSpace;

    /**
     * Returns the spaces new publishes are embedded in: the active one and the
     * one being built, when there are.
     *
     * @return list<EmbeddingSpace>
     */
    public function writableSpaces(): array;

    /**
     * Starts a space for this model in the building state, or returns the one
     * already building for it.
     */
    public function openSpace(string $provider, string $model, int $dimensions, int $recipe): EmbeddingSpace;

    /**
     * Moves a space to a new state; making one active retires the one active before.
     */
    public function setState(int $spaceId, SpaceState $state): void;

    /**
     * Records how many items a space has done and wants.
     */
    public function setProgress(int $spaceId, int $itemsDone, int $itemsWanted): void;

    /**
     * Deletes a space, its rows and its index.
     */
    public function dropSpace(int $spaceId): void;

    /**
     * Stores or replaces an item's vector in a space.
     *
     * @param  string  $textHash  the SHA-256 of the exact text, recipe version and space, as 32 raw bytes
     * @param  list<float>  $vector  as many numbers as the space has dimensions
     */
    public function put(int $spaceId, string $contentId, string $language, string $type, string $textHash, string $revisionId, array $vector): void;

    /**
     * Returns the hash an item's stored vector was made from in a space, or
     * null when it has none, so an unchanged text costs nothing.
     */
    public function textHash(int $spaceId, string $contentId): ?string;

    /**
     * Deletes an item's vectors in every space.
     */
    public function forget(string $contentId): void;

    /**
     * Returns an item's stored vector in a space, or null when it has none.
     *
     * @return list<float>|null
     */
    public function vectorOf(int $spaceId, string $contentId): ?array;

    /**
     * Returns the published items nearest to a vector in a space, closest
     * first, in one language, filtered as the request says.
     *
     * @param  list<float>  $vector
     *
     * @return list<NearHit>
     */
    public function nearestToVector(int $spaceId, array $vector, string $language, NearRequest $request): array;

    /**
     * Returns how close each candidate with a stored vector in a space is to
     * a vector, closest first; candidates without one are left out.
     *
     * @param  list<float>  $vector
     * @param  list<string>  $candidateIds
     *
     * @return list<NearHit>
     */
    public function similarityTo(int $spaceId, array $vector, array $candidateIds): array;

    /**
     * Returns how many published items have a vector in a space.
     */
    public function countIn(int $spaceId): int;

    /**
     * Returns the IDs of the spaces retired before a time, for the daily
     * sweep that drops them (issue 948).
     *
     * @return list<int>
     */
    public function retiredBefore(DateTimeInterface $before): array;
}
