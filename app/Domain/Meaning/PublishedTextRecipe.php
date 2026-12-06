<?php

/**
 * The recipe, version 1, for the text Teme turns into an item's vector
 * (issue 948): the title, the SEO description or else the excerpt, the
 * names of its categories and tags, then the body's plain text, cut at about
 * 2,000 tokens. Read only from the published revision.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;
use App\Domain\Fields\BuiltInFields;
use Illuminate\Support\Facades\DB;

/**
 * Builds an item's text to embed from its published revision alone, so a
 * draft's words are never sent in the background.
 */
final readonly class PublishedTextRecipe implements MeaningRecipe
{
    /**
     * About 2,000 tokens of English prose, at about four characters a token.
     */
    public const int BODY_CHARACTERS = 8_000;

    /**
     * Returns the text, or an empty string when the item has no published
     * revision, or is trashed or no longer published.
     */
    public function textFor(Content $content): string
    {
        if ($content->trashed() || $content->status !== 'published' || $content->published_revision_id === null) {
            return '';
        }

        $revision = DB::table('content_revisions')->where('id', $content->published_revision_id)->first(['title', 'plain_text', 'fields']);

        if ($revision === null) {
            return '';
        }

        $fields = (array) json_decode((string) ($revision->fields ?? '{}'), true);
        $description = self::line($fields[BuiltInFields::META_DESCRIPTION] ?? null);
        $summary = $description !== '' ? $description : self::line($fields[BuiltInFields::EXCERPT] ?? null);

        $terms = DB::table('content_terms')
            ->join('terms', 'terms.id', '=', 'content_terms.term_id')
            ->where('content_terms.content_id', $content->id)
            ->where('content_terms.scope', 'published')
            ->orderByRaw("CASE terms.taxonomy WHEN 'category' THEN 0 ELSE 1 END")
            ->orderBy('content_terms.position')
            ->pluck('terms.name')
            ->map(fn (mixed $name): string => self::line($name))
            ->filter(fn (string $name): bool => $name !== '')
            ->all();

        $parts = [
            self::line($revision->title),
            $summary,
            implode(', ', $terms),
            self::cut(trim((string) $revision->plain_text), self::BODY_CHARACTERS),
        ];

        return implode("\n\n", array_values(array_filter($parts, fn (string $part): bool => $part !== '')));
    }

    /**
     * A value as one trimmed line, or an empty string for anything but text.
     */
    private static function line(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    }

    /**
     * The text cut to at most this many characters, at the last space before the cut.
     */
    private static function cut(string $text, int $characters): string
    {
        if (mb_strlen($text) <= $characters) {
            return $text;
        }

        $cut = mb_substr($text, 0, $characters);
        $space = mb_strrpos($cut, ' ');

        return $space === false ? $cut : mb_substr($cut, 0, $space);
    }
}
