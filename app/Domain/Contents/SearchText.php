<?php

/**
 * Keeps an item's search columns equal to its published revision: the title
 * and plain text, and the words of its fields marked for search, a plugin's
 * own fields among them (issue 856), while the item is live and published, stemmed by its
 * language's rules (I-435), nothing otherwise, so a draft's words are never
 * found before they are public.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Contents\Models\Content;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Site\SiteLanguage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class SearchText
{
    /**
     * How much text is indexed at first: far under the 1 MB vector limit for ordinary prose.
     */
    private const int INDEXED_BYTES = 400_000;

    /**
     * Brings one item's search_text and search_tsv into line. Call in every
     * content Operation's perform(), after the content row is saved.
     */
    public static function sync(Content $content): void
    {
        // Its vectors follow the same rule: forgotten here, or queued after commit (issue 948).
        app(MeaningIndex::class)->changed($content);

        $published = ! $content->trashed() && $content->status === 'published' && $content->published_revision_id !== null
            ? DB::table('content_revisions')->where('id', $content->published_revision_id)->first(['title', 'plain_text', 'fields'])
            : null;

        if ($published === null) {
            DB::table('contents')->where('id', $content->id)->update(['search_text' => null, 'search_tsv' => null, 'search_config' => null]);

            return;
        }

        $title = (string) $published->title;
        $text = (string) $published->plain_text;
        $fields = (array) json_decode((string) ($published->fields ?? '{}'), true);
        $words = [];

        // Only the words search finds: snippets read search_text, the body's alone.
        foreach (app(FieldRegistry::class)->forType($content->type) as $field) {
            if ($field->search) {
                $words[] = trim($field->type->text($field, $fields[$field->key] ?? null));
            }
        }

        $words = [...$words, ...app(PluginSearchFields::class)->searchWords($content->type, $fields)];

        $extra = trim(implode(' ', array_filter($words, fn (string $word): bool => $word !== '')));
        $language = app(SiteLanguage::class);
        $config = $language->searchConfig($language->forContent($content));

        // search_config records the rules used, so a change of language knows what to rebuild.
        // PostgreSQL refuses a search vector over 1 MB (issue 134): index a bounded
        // amount, and halve it until the database accepts it, so publishing never
        // fails because of search. The full text stays in search_text.
        $indexed = self::bounded($title.' '.$text.($extra === '' ? '' : ' '.$extra), self::INDEXED_BYTES);

        while (true) {
            try {
                DB::transaction(fn () => DB::statement(
                    'UPDATE contents SET search_text = ?, search_tsv = to_tsvector(?::regconfig, coalesce(?, \'\')), search_config = ? WHERE id = ?',
                    [$text, $config, $indexed, $config, $content->id],
                ));

                return;
            } catch (QueryException $e) {
                if (! str_contains($e->getMessage(), 'SQLSTATE[54000]') || strlen($indexed) < 1024) {
                    throw $e;
                }

                $indexed = self::bounded($indexed, intdiv(strlen($indexed), 2));
            }
        }
    }

    /**
     * The text cut to at most this many bytes, at the last space before the cut.
     */
    private static function bounded(string $text, int $bytes): string
    {
        if (strlen($text) <= $bytes) {
            return $text;
        }

        $cut = mb_strcut($text, 0, $bytes);
        $space = strrpos($cut, ' ');

        return $space === false ? $cut : substr($cut, 0, $space);
    }
}
