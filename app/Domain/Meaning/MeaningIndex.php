<?php

/**
 * What Teme keeps a vector for, and when (issue 948): only items a visitor
 * who isn't signed in can read (published, public, no password) of
 * searchable types, from their published revision. SearchText::sync() and
 * ChangeVisibility tell it of every change, so an item that stops being
 * readable by anyone loses its vectors in the same Operation, and one whose
 * published text changed queues its embedding after commit.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Visibility;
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
        private MeaningRecipe $recipe,
    ) {}

    /**
     * Called by SearchText::sync() in every content Operation's perform(),
     * and by ChangeVisibility: forgets the vectors of an item no longer
     * readable by anyone, inside that Operation; queues an embedding, after
     * commit, for one whose published text a space lacks, while the feature
     * is on. Sends nothing itself.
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

        if (MeaningSection::on() && $this->stale($content)) {
            EmbedContent::soon((string) $content->id);
        }
    }

    /**
     * Returns whether an item should have a vector: live, published, with a
     * published revision, readable by anyone, of a type the site marks
     * searchable.
     */
    public function wanted(Content $content): bool
    {
        return self::readableByAnyone($content)
            && in_array((string) $content->type, $this->searchableTypes(), true);
    }

    /**
     * Returns whether a visitor who isn't signed in can read an item: live,
     * published, with a published revision, public and with no password. The
     * one rule for what is sent in the background, as the store's reads ask.
     */
    public static function readableByAnyone(Content $content): bool
    {
        return ! $content->trashed()
            && $content->status === 'published'
            && $content->published_revision_id !== null
            && $content->visibility === Visibility::Public;
    }

    /**
     * Returns whether a space new publishes go to lacks the item's current
     * text, so a draft save or a reindex of an unchanged item queues nothing.
     */
    private function stale(Content $content): bool
    {
        $spaces = $this->store->writableSpaces();

        if ($spaces === []) {
            return false;
        }

        $text = $this->recipe->textFor($content);

        if ($text === '') {
            return false;
        }

        foreach ($spaces as $space) {
            if ($this->store->textHash($space->id, (string) $content->id) !== self::hash($text, $space)) {
                return true;
            }
        }

        return false;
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
            ->where('visibility', Visibility::Public->value)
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
