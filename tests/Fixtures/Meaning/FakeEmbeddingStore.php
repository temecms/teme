<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use App\Domain\Meaning\EmbeddingSpace;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\SpaceState;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearRequest;

/**
 * An embedding store for tests that keeps its spaces and vectors in memory,
 * reading the contents table only to leave out what isn't published, as the
 * real store's join does. Bound by meaningFakes() in tests/Pest.php.
 */
final class FakeEmbeddingStore implements EmbeddingStore
{
    public bool $isAvailable = true;

    /** Whether reads of near items fail, as a database error would. */
    public bool $readsFail = false;

    /** @var array<int, CarbonImmutable> when each space was retired */
    public array $retiredAt = [];

    /** @var list<list<string>> the excluded IDs of each nearest-items read, in order */
    public array $excludedAsked = [];

    /** @var array<int, EmbeddingSpace> */
    public array $spaces = [];

    /** @var array<int, array<string, array{language: string, type: string, hash: string, revision: string, vector: list<float>}>> */
    public array $rows = [];

    private int $next = 1;

    public function available(): bool
    {
        return $this->isAvailable;
    }

    public function ensure(): void {}

    public function activeSpace(): ?EmbeddingSpace
    {
        return $this->inState(SpaceState::Active);
    }

    public function buildingSpace(): ?EmbeddingSpace
    {
        return $this->inState(SpaceState::Building);
    }

    public function space(int $spaceId): ?EmbeddingSpace
    {
        return $this->spaces[$spaceId] ?? null;
    }

    public function writableSpaces(): array
    {
        return array_values(array_filter([$this->activeSpace(), $this->buildingSpace()]));
    }

    public function openSpace(string $provider, string $model, int $dimensions, int $recipe): EmbeddingSpace
    {
        $this->guard();

        foreach ($this->spaces as $space) {
            if ($space->provider === $provider && $space->model === $model && $space->dimensions === $dimensions && $space->recipe === $recipe) {
                if ($space->state === SpaceState::Retired) {
                    $this->retireBuilding();

                    return $this->spaces[$space->id] = $this->with($space, SpaceState::Building);
                }

                if ($space->state === SpaceState::Active) {
                    $this->retireBuilding();
                }

                return $space;
            }
        }

        $this->retireBuilding();
        $id = $this->next++;
        $this->rows[$id] = [];

        return $this->spaces[$id] = new EmbeddingSpace($id, $provider, $model, $dimensions, $recipe, SpaceState::Building, 0, 0);
    }

    public function setState(int $spaceId, SpaceState $state): void
    {
        if ($state === SpaceState::Active && ($active = $this->activeSpace()) !== null && $active->id !== $spaceId) {
            $this->spaces[$active->id] = $this->with($active, SpaceState::Retired);
        }

        $this->spaces[$spaceId] = $this->with($this->spaces[$spaceId], $state);
    }

    public function setProgress(int $spaceId, int $itemsDone, int $itemsWanted): void
    {
        $space = $this->spaces[$spaceId];
        $this->spaces[$spaceId] = new EmbeddingSpace($space->id, $space->provider, $space->model, $space->dimensions, $space->recipe, $space->state, $itemsDone, $itemsWanted);
    }

    public function dropSpace(int $spaceId): void
    {
        unset($this->spaces[$spaceId], $this->rows[$spaceId]);
    }

    public function put(int $spaceId, string $contentId, string $language, string $type, string $textHash, string $revisionId, array $vector): void
    {
        $this->guard();

        if (count($vector) !== $this->spaces[$spaceId]->dimensions) {
            throw new LogicException('A vector of the wrong size.');
        }

        $this->rows[$spaceId][$contentId] = ['language' => $language, 'type' => $type, 'hash' => $textHash, 'revision' => $revisionId, 'vector' => $vector];
    }

    public function textHash(int $spaceId, string $contentId): ?string
    {
        return $this->rows[$spaceId][$contentId]['hash'] ?? null;
    }

    public function forget(string $contentId): void
    {
        foreach (array_keys($this->rows) as $spaceId) {
            unset($this->rows[$spaceId][$contentId]);
        }
    }

    public function vectorOf(int $spaceId, string $contentId): ?array
    {
        return $this->rows[$spaceId][$contentId]['vector'] ?? null;
    }

    public function nearestToVector(int $spaceId, array $vector, string $language, NearRequest $request): array
    {
        if ($this->readsFail) {
            throw new RuntimeException('The store can’t be read.');
        }

        $this->excludedAsked[] = $request->excludeIds;
        $hits = [];

        foreach ($this->published($spaceId) as $contentId => $row) {
            if ($row['language'] !== $language || in_array($contentId, $request->excludeIds, true) || ($request->types !== null && ! in_array($row['type'], $request->types, true))) {
                continue;
            }

            $similarity = self::cosine($vector, $row['vector']);

            if ($request->minSimilarity === null || $similarity >= $request->minSimilarity) {
                $hits[] = new NearHit($contentId, $similarity, $row['stale']);
            }
        }

        usort($hits, fn (NearHit $one, NearHit $other): int => $other->similarity <=> $one->similarity);

        return array_slice($hits, 0, $request->limit);
    }

    public function similarityTo(int $spaceId, array $vector, array $candidateIds): array
    {
        if ($this->readsFail) {
            throw new RuntimeException('The store can’t be read.');
        }

        $hits = [];

        foreach ($this->published($spaceId) as $contentId => $row) {
            if (in_array($contentId, $candidateIds, true)) {
                $hits[] = new NearHit($contentId, self::cosine($vector, $row['vector']), $row['stale']);
            }
        }

        usort($hits, fn (NearHit $one, NearHit $other): int => $other->similarity <=> $one->similarity);

        return $hits;
    }

    public function countIn(int $spaceId): int
    {
        return count($this->published($spaceId));
    }

    public function retiredBefore(DateTimeInterface $before): array
    {
        $ids = [];

        foreach ($this->retiredAt as $id => $at) {
            if (isset($this->spaces[$id]) && $this->spaces[$id]->state === SpaceState::Retired && $at < $before) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * The space's rows whose item is live, published and public, as the real
     * store's reads ask, each marked stale
     * when made from another revision than the one published now.
     *
     * @return array<string, array{language: string, type: string, stale: bool, vector: list<float>}>
     */
    private function published(int $spaceId): array
    {
        $rows = $this->rows[$spaceId] ?? [];

        if ($rows === []) {
            return [];
        }

        $live = DB::table('contents')->whereIn('id', array_keys($rows))->where('status', 'published')->whereNull('deleted_at')
            ->where('visibility', 'public')
            ->pluck('published_revision_id', 'id')->all();
        $kept = [];

        foreach ($rows as $contentId => $row) {
            if (array_key_exists($contentId, $live)) {
                $kept[$contentId] = ['language' => $row['language'], 'type' => $row['type'], 'stale' => $live[$contentId] !== $row['revision'], 'vector' => $row['vector']];
            }
        }

        return $kept;
    }

    /**
     * @param  list<float>  $one
     * @param  list<float>  $other
     */
    private static function cosine(array $one, array $other): float
    {
        $dot = 0.0;
        $a = 0.0;
        $b = 0.0;

        foreach ($one as $index => $value) {
            $dot += $value * $other[$index];
            $a += $value * $value;
            $b += $other[$index] * $other[$index];
        }

        return $a === 0.0 || $b === 0.0 ? 0.0 : round($dot / (sqrt($a) * sqrt($b)), 6);
    }

    private function inState(SpaceState $state): ?EmbeddingSpace
    {
        foreach ($this->spaces as $space) {
            if ($space->state === $state) {
                return $space;
            }
        }

        return null;
    }

    private function retireBuilding(): void
    {
        $building = $this->buildingSpace();

        if ($building !== null) {
            $this->spaces[$building->id] = $this->with($building, SpaceState::Retired);
        }
    }

    private function with(EmbeddingSpace $space, SpaceState $state): EmbeddingSpace
    {
        if ($state === SpaceState::Retired && $space->state !== SpaceState::Retired) {
            $this->retiredAt[$space->id] = now()->toImmutable();
        }

        return new EmbeddingSpace($space->id, $space->provider, $space->model, $space->dimensions, $space->recipe, $state, $space->itemsDone, $space->itemsWanted);
    }

    private function guard(): void
    {
        if (! $this->isAvailable) {
            throw new LogicException('The store isn’t available.');
        }
    }
}
