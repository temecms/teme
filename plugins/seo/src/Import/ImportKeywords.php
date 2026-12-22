<?php

/**
 * Brings each post's and page's target keyword from Yoast SEO or Rank Math
 * as Teme imports a WordPress site. Both allow several: the first is the
 * item's, and the others are kept in the index, unseen.
 *
 * @package teme/seo
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Import;

use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\WordPressImporter;
use Teme\Contracts\Import\WordPressRecord;
use Teme\Seo\Keywords\Keyword;
use Teme\Seo\Storage\ItemIndex;

final class ImportKeywords implements WordPressImporter
{
    /** The most other keywords kept for an item. */
    private const int MOST_OTHERS = 20;

    /**
     * Teme SEO reads no option.
     */
    public function options(array $options, ImportScope $scope): void {}

    /**
     * Fills in the item's target keyword where it has none.
     */
    public function record(WordPressRecord $record, ImportScope $scope): ImportOutcome
    {
        $keywords = self::keywords($record->meta);

        if ($keywords === []) {
            return ImportOutcome::skipped(__('It had no keyword.'));
        }

        $item = $scope->itemFor($record->sourceId);

        if ($item === null) {
            return ImportOutcome::skipped(__('The import didn’t bring this post, so its keyword has nowhere to go.'));
        }

        if (mb_strlen($keywords[0]) > Keyword::LONGEST) {
            return ImportOutcome::failed(__('Its keyword is longer than :count characters.', ['count' => Keyword::LONGEST]));
        }

        try {
            $scope->fillOwn($record->sourceId, [Keyword::FIELD => $keywords[0]]);
        } catch (WriteRefused $refused) {
            return ImportOutcome::failed($refused->getMessage());
        }

        // No hook tells of it, so the next pass of the index reads the item.
        $index = new ItemIndex;
        $index->remember($item);
        $index->keepOtherKeywords($item->id, array_slice($keywords, 1, self::MOST_OTHERS));

        return ImportOutcome::imported();
    }

    /**
     * The post's keywords, the main one first and none twice: Yoast SEO's,
     * as Teme reads its titles first too, or Rank Math's when it has none.
     *
     * @param  array<string, list<mixed>>  $meta
     *
     * @return list<string>
     */
    public static function keywords(array $meta): array
    {
        $text = fn (string $key): string => is_string($meta[$key][0] ?? null) ? $meta[$key][0] : '';
        // Yoast SEO Premium keeps the others as JSON, each with its score.
        $others = json_decode($text('_yoast_wpseo_focuskeywords'), true);
        $yoast = [$text('_yoast_wpseo_focuskw'), ...array_map(fn (mixed $one): mixed => is_array($one) ? ($one['keyword'] ?? null) : null, is_array($others) ? array_values($others) : [])];

        return self::distinct($yoast) ?: self::distinct(explode(',', $text('rank_math_focus_keyword')));
    }

    /**
     * @param  array<int, mixed>  $words
     *
     * @return list<string>
     */
    private static function distinct(array $words): array
    {
        $kept = [];

        foreach ($words as $one) {
            // WordPress keeps some plugins' text with its characters written as HTML does.
            $keyword = Keyword::from(is_string($one) ? html_entity_decode($one, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null);

            if ($keyword !== null) {
                $kept[$keyword->key()] ??= $keyword->words;
            }
        }

        return array_values($kept);
    }
}
