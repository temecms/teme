<?php

/**
 * Turns up to 100 items into vectors for one space (issue 948): each item's
 * text by the recipe, an item whose text, recipe and space are unchanged
 * left out so it costs nothing, and the rest sent in one request to exactly
 * the space's model, never another.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use UnexpectedValueException;

/**
 * Makes one batch's vectors, ready for StoreEmbeddings; stores nothing itself.
 */
final readonly class MeaningBatch
{
    /** How long one send may hold the site's sending lock before it lapses. */
    public const int SENDING_SECONDS = 300;

    /**
     * Returns the lock a send of the site's own texts holds, from reading
     * what is stored to storing what came back, so no text is sent twice:
     * not by two runs, nor by a run and a publish (issue 948).
     */
    public static function sending(): Lock
    {
        return Cache::lock('meaning.sending', self::SENDING_SECONDS);
    }

    public function __construct(
        private EmbeddingStore $store,
        private EmbedsTexts $texts,
        private MeaningRecipe $recipe,
        private MeaningIndex $index,
    ) {}

    /**
     * Returns the vectors made for the items that needed one, and what the
     * request cost; no request is sent when none did.
     *
     * @param  iterable<Content>  $contents  at most 100
     *
     * @return array{items: list<array{contentId: string, revisionId: string, language: string, type: string, hash: string, vector: list<float>}>, costMicrounits: int}
     *
     * @throws EmbeddingsPaused when the provider asks for fewer requests or the budget is reached
     */
    public function embed(EmbeddingSpace $space, iterable $contents): array
    {
        $pending = [];
        $texts = [];

        foreach ($contents as $content) {
            if (! $this->index->wanted($content)) {
                continue;
            }

            $text = $this->recipe->textFor($content);
            $hash = MeaningIndex::hash($text, $space);

            if ($text === '' || $this->store->textHash($space->id, (string) $content->id) === $hash) {
                continue;
            }

            $pending[] = [
                'contentId' => (string) $content->id,
                'revisionId' => (string) $content->published_revision_id,
                'language' => $this->index->languageOf($content),
                'type' => (string) $content->type,
                'hash' => $hash,
            ];
            $texts[] = $text;
        }

        if ($pending === []) {
            return ['items' => [], 'costMicrounits' => 0];
        }

        $made = $this->texts->embed($texts, "{$space->provider}:{$space->model}");

        // Vectors of another shape can't be compared with the space's: never stored.
        if ($made->provider !== $space->provider || $made->model !== $space->model || $made->dimensions !== $space->dimensions || count($made->vectors) !== count($pending)) {
            throw new UnexpectedValueException("The embedding model answered with vectors that don’t fit the space {$space->name()}.");
        }

        $items = [];

        foreach ($pending as $number => $item) {
            $items[] = [...$item, 'vector' => array_map(floatval(...), $made->vectors[$number])];
        }

        return ['items' => $items, 'costMicrounits' => $made->costMicrounits ?? 0];
    }
}
