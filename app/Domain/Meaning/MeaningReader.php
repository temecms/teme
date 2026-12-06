<?php

/**
 * Reads what Teme has learned (issue 948): whether the site can find items
 * by meaning now and why not, the one space reads use, and the published
 * items nearest a vector in it. It never sends anything, and never reads
 * two spaces in one answer.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Visibility;
use Teme\Contracts\Meaning\MeaningRefused;
use Teme\Contracts\Meaning\MeaningStatus;
use Teme\Contracts\Meaning\NearHits;
use Teme\Contracts\Meaning\NearRequest;

/**
 * Core's side of the socket: status, and the reads of stored vectors.
 */
final readonly class MeaningReader
{
    public function __construct(
        private EmbeddingStore $store,
        private EmbedsTexts $texts,
        private MeaningIndex $index,
        private AiSpend $spend,
    ) {}

    /**
     * Returns whether the site can answer now, and the first reason it
     * can't: no extension, off, no model, still building, or the budget.
     */
    public function status(): MeaningStatus
    {
        $wanted = fn (): int => $this->index->wantedCount();

        if (! $this->store->available()) {
            return new MeaningStatus(false, 'no-extension', null, 0, $wanted());
        }

        $active = $this->store->activeSpace();
        $done = $active === null ? 0 : $this->store->countIn($active->id);

        if (! MeaningSection::on()) {
            return new MeaningStatus(false, 'off', null, 0, $wanted());
        }

        $model = MeaningSection::model();

        if ($model === null || array_filter($this->texts->models(), fn (EmbeddingModel $offered): bool => $offered->ref() === $model) === []) {
            return new MeaningStatus(false, 'no-model', $active?->name(), $done, $wanted());
        }

        if ($active === null) {
            return new MeaningStatus(false, 'building', null, 0, $wanted());
        }

        if ($this->spend->budgetReached()) {
            return new MeaningStatus(false, 'budget', $active->name(), $done, $wanted());
        }

        return new MeaningStatus(true, 'ok', $active->name(), $done, $wanted());
    }

    /**
     * Returns the space reads use, or null while there is none to read:
     * no extension, switched off, or nothing learned yet.
     */
    public function readable(): ?EmbeddingSpace
    {
        if (! $this->store->available() || ! MeaningSection::on()) {
            return null;
        }

        return $this->store->activeSpace();
    }

    /**
     * Returns the published item with this ID, or refuses: a draft, or an
     * item private or protected by a password, has no stored vector, and a
     * draft's words are sent only when a plugin sends them.
     *
     * @throws MeaningRefused
     */
    public function published(string $contentId): Content
    {
        $content = Content::query()->find($contentId);

        if ($content !== null && $content->status === 'published' && ! $content->trashed() && $content->visibility !== Visibility::Public) {
            throw new MeaningRefused(__('That item is private or protected by a password, so Teme keeps no meaning for it.'));
        }

        if ($content === null || ! $this->index->wanted($content)) {
            throw new MeaningRefused(__('That item isn’t published, so Teme keeps no meaning for it. Send its text with nearText() instead.'));
        }

        return $content;
    }

    /**
     * Returns the published items nearest a vector in a space, in a
     * language, as the request filters them.
     *
     * @param  list<float>  $vector
     */
    public function nearVector(EmbeddingSpace $space, array $vector, string $language, NearRequest $request): NearHits
    {
        return new NearHits($this->store->nearestToVector($space->id, $vector, $language, $request), $space->name());
    }

    /**
     * Returns how close each candidate with a stored vector is to a vector.
     *
     * @param  list<float>  $vector
     * @param  list<string>  $candidateIds
     */
    public function scoreVector(EmbeddingSpace $space, array $vector, array $candidateIds): NearHits
    {
        return new NearHits($this->store->similarityTo($space->id, $vector, array_values(array_unique($candidateIds))), $space->name());
    }

    /**
     * Returns an item's stored vector in a space, or null when it has none.
     *
     * @return list<float>|null
     */
    public function vectorOf(EmbeddingSpace $space, string $contentId): ?array
    {
        return $this->store->vectorOf($space->id, $contentId);
    }

    /**
     * Returns the language an item's vector is filed under.
     */
    public function languageOf(Content $content): string
    {
        return $this->index->languageOf($content);
    }
}
