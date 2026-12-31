<?php

/**
 * The editor's checks on where an item uses its target keyword.
 *
 * @package teme/seo
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Keywords;

use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\CheckResult;
use Teme\Seo\Document\Article;
use Teme\Seo\Storage\ItemIndex;

final readonly class KeywordChecks
{
    /** The share of an article's words above which the keyword reads as repeated for search engines. */
    private const float TOO_OFTEN = 0.03;

    /** The fewest words an article has before its keyword can be used too often. */
    private const int LONG_ENOUGH = 100;

    public function __construct(private ItemIndex $index) {}

    /**
     * Returns one line when the item has no target keyword, and otherwise
     * how many places use it, which Teme says under the field too, and one
     * line for each place it is looked for.
     *
     * @return list<CheckResult>
     */
    public function check(CheckedItem $item): array
    {
        $keyword = Keyword::of($item->own);

        if ($keyword === null) {
            return [new CheckResult('keyword', CheckResult::IMPROVE, __('None yet.'), ownField: Keyword::FIELD)];
        }

        $article = Article::read($item->document);

        $places = array_values(array_filter([
            $this->title($keyword, $item),
            $this->address($keyword, $item),
            $this->firstParagraph($keyword, $article),
            $this->description($keyword, $item),
            $this->headings($keyword, $article),
            $this->images($keyword, $article),
        ]));

        return array_values(array_filter([
            $this->summary($places),
            ...$places,
            $this->use($keyword, $article),
            $this->others($keyword, $item),
        ]));
    }

    /**
     * How many of the places looked at use the keyword. Each says for itself
     * what to improve, so this one asks for it only when none does.
     *
     * @param  list<CheckResult>  $places
     */
    private function summary(array $places): CheckResult
    {
        $used = count(array_filter($places, fn (CheckResult $place): bool => $place->state === CheckResult::OK));

        return new CheckResult(
            'keyword',
            $used === 0 ? CheckResult::IMPROVE : CheckResult::OK,
            __('Used in :used of :places places.', ['used' => $used, 'places' => count($places)]),
            ownField: Keyword::FIELD,
        );
    }

    private function title(Keyword $keyword, CheckedItem $item): CheckResult
    {
        $seoTitle = self::text($item->fields['seo_title'] ?? null);

        // With no SEO title, search engines are given the item's own.
        if ($seoTitle === '') {
            return $keyword->in($item->title)
                ? new CheckResult('keyword-title', CheckResult::OK, __('Uses the target keyword.'))
                : new CheckResult('keyword-title', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'), field: 'title');
        }

        return $keyword->in($seoTitle)
            ? new CheckResult('keyword-title', CheckResult::OK, __('Uses the target keyword.'), label: __('SEO title'))
            : new CheckResult('keyword-title', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'), label: __('SEO title'), field: 'seo_title');
    }

    private function address(Keyword $keyword, CheckedItem $item): ?CheckResult
    {
        return match ($keyword->inSlug($item->slug)) {
            null => null,
            true => new CheckResult('keyword-address', CheckResult::OK, __('Uses the target keyword.')),
            false => new CheckResult('keyword-address', CheckResult::IMPROVE, __('Doesn’t use the target keyword.')),
        };
    }

    private function firstParagraph(Keyword $keyword, Article $article): ?CheckResult
    {
        if ($article->paragraphs === []) {
            return null;
        }

        return $keyword->in($article->paragraphs[0])
            ? new CheckResult('keyword-first', CheckResult::OK, __('Uses the target keyword.'))
            : new CheckResult('keyword-first', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'));
    }

    private function description(Keyword $keyword, CheckedItem $item): CheckResult
    {
        $description = self::text($item->fields['meta_description'] ?? null);

        if ($description === '') {
            $description = self::text($item->fields['excerpt'] ?? null);
        }

        return $keyword->in($description)
            ? new CheckResult('keyword-description', CheckResult::OK, __('Uses the target keyword.'))
            : new CheckResult('keyword-description', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'), field: 'meta_description');
    }

    private function headings(Keyword $keyword, Article $article): ?CheckResult
    {
        if ($article->headings === []) {
            return null;
        }

        return array_any($article->headings, fn (string $heading): bool => $keyword->in($heading))
            ? new CheckResult('keyword-headings', CheckResult::OK, __('Uses the target keyword.'))
            : new CheckResult('keyword-headings', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'));
    }

    private function images(Keyword $keyword, Article $article): ?CheckResult
    {
        if ($article->alts === []) {
            return null;
        }

        return array_any($article->alts, fn (string $alt): bool => $keyword->in($alt))
            ? new CheckResult('keyword-images', CheckResult::OK, __('Uses the target keyword.'))
            : new CheckResult('keyword-images', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'));
    }

    private function use(Keyword $keyword, Article $article): ?CheckResult
    {
        if ($article->words === 0) {
            return null;
        }

        $times = $keyword->count($article->text);
        $words = $article->words;

        if ($times === 0) {
            return new CheckResult('keyword-use', CheckResult::IMPROVE, __('Doesn’t use the target keyword.'));
        }

        $counts = ['times' => $times, 'words' => number_format($words)];

        return $words >= self::LONG_ENOUGH && $times > 2 && $times / $words > self::TOO_OFTEN
            ? new CheckResult('keyword-use', CheckResult::IMPROVE, __(':times in :words words. That can read as written for search engines.', $counts))
            : new CheckResult('keyword-use', CheckResult::OK, __(':times in :words words.', $counts));
    }

    /**
     * Only a published item is named: a draft's title is nobody else's to see.
     */
    private function others(Keyword $keyword, CheckedItem $item): CheckResult
    {
        $other = $this->index->publishedWithKeyword($keyword->key(), $item->language, $item->itemId);

        return $other === null
            ? new CheckResult('keyword-others', CheckResult::OK, __('None has this target keyword.'))
            : new CheckResult('keyword-others', CheckResult::IMPROVE, __('“:title” has it too, so the two compete in search.', [
                'title' => mb_strlen($other) > 150 ? mb_substr($other, 0, 149).'…' : $other,
            ]), ownField: Keyword::FIELD);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
