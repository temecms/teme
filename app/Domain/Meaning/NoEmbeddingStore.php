<?php

/**
 * The embedding store of a site that has none (issue 948): no vector
 * extension, so nothing is kept and nothing is found. Bound only when
 * nothing else binds EmbeddingStore.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use DateTimeInterface;
use LogicException;
use Teme\Contracts\Meaning\NearRequest;

/**
 * Says it isn't available, reads nothing and refuses to open a space.
 */
final class NoEmbeddingStore implements EmbeddingStore
{
    public function available(): bool
    {
        return false;
    }

    public function ensure(): void {}

    public function activeSpace(): ?EmbeddingSpace
    {
        return null;
    }

    public function buildingSpace(): ?EmbeddingSpace
    {
        return null;
    }

    public function space(int $spaceId): ?EmbeddingSpace
    {
        return null;
    }

    public function writableSpaces(): array
    {
        return [];
    }

    public function openSpace(string $provider, string $model, int $dimensions, int $recipe): EmbeddingSpace
    {
        throw new LogicException('This site has no embedding store.');
    }

    public function setState(int $spaceId, SpaceState $state): void {}

    public function setProgress(int $spaceId, int $itemsDone, int $itemsWanted): void {}

    public function dropSpace(int $spaceId): void {}

    public function put(int $spaceId, string $contentId, string $language, string $type, string $textHash, string $revisionId, array $vector): void {}

    public function textHash(int $spaceId, string $contentId): ?string
    {
        return null;
    }

    public function forget(string $contentId): void {}

    public function vectorOf(int $spaceId, string $contentId): ?array
    {
        return null;
    }

    public function nearestToVector(int $spaceId, array $vector, string $language, NearRequest $request): array
    {
        return [];
    }

    public function similarityTo(int $spaceId, array $vector, array $candidateIds): array
    {
        return [];
    }

    public function countIn(int $spaceId): int
    {
        return 0;
    }

    public function retiredBefore(DateTimeInterface $before): array
    {
        return [];
    }
}
