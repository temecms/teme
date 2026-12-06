<?php

/**
 * What Teme keeps a vector for, and when (issue 948): published items of
 * searchable types, from their published revision, exactly when search
 * keeps their words. SearchText::sync() tells it of every change, so an item
 * that stops being published loses its vectors in the same Operation, and
 * one published queues its embedding after commit.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\Jobs\EmbedContent;
use App\Domain\Site\SiteLanguage;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Decides which items have a vector, the hash that says a vector is current,
 * and the language an item's vector is filed under.
 */
final readonly class MeaningIndex
{
    public function __construct(
        private EmbeddingStore $store,
        private ContentTypeRegistry $types,
        private SiteLanguage $language,
    ) {}

    /**
     * Called by SearchText::sync() in every content Operation's perform():
     * forgets the vectors of an item no longer published, inside that
     * Operation; queues an embedding, after commit, for one that is, while
     * the feature is on. Sends nothing itself.
     */
    public function changed(Content $content): void
    {
        if (! $this->store->available()) {
            return;
        }

        if (! $this->wanted($content)) {
            $this->store->forget((string) $content->id);

            return;
        }

        if (MeaningSection::on() && $this->store->writableSpaces() !== []) {
            EmbedContent::soon((string) $content->id);
        }
    }

    /**
     * Returns whether an item should have a vector: live, published, with a
     * published revision, of a type the site marks searchable.
     */
    public function wanted(Content $content): bool
    {
        return ! $content->trashed()
            && $content->status === 'published'
            && $content->published_revision_id !== null
            && in_array((string) $content->type, $this->searchableTypes(), true);
    }

    /**
     * Returns the keys of the types the site marks searchable.
     *
     * @return list<string>
     */
    public function searchableTypes(): array
    {
        return array_values(array_map(
            fn (ContentType $type): string => $type->key,
            array_filter($this->types->all(), fn (ContentType $type): bool => $type->searchable),
        ));
    }

    /**
     * Returns the query of every item that should have a vector, by ID.
     */
    public function wantedQuery(): Builder
    {
        return DB::table('contents')
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->whereNotNull('published_revision_id')
            ->whereIn('type', $this->searchableTypes());
    }

    /**
     * Returns how many items should have a vector.
     */
    public function wantedCount(): int
    {
        return $this->wantedQuery()->count();
    }

    /**
     * Returns the language tag an item's vector is filed under: its own, or
     * the site's for none.
     */
    public function languageOf(Content $content): string
    {
        return $this->language->forContent($content);
    }

    /**
     * Returns the SHA-256, as 32 raw bytes, of the exact text, the recipe
     * version and the space, so an unchanged text in the same space costs
     * nothing to publish again.
     */
    public static function hash(string $text, EmbeddingSpace $space): string
    {
        return hash('sha256', $text."\n".MeaningRecipe::VERSION."\n".$space->name(), true);
    }
}
