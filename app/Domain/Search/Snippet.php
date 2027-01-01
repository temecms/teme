<?php

/**
 * A search result's snippet: read from PostgreSQL's ts_headline, which marks
 * the matches with two private-use characters, and written as safe HTML for
 * the page, core's and a plugin's search engine's alike. Each piece of text
 * is escaped by itself and only core writes a <mark>, so nothing in the text
 * is ever markup. The one place search output is printed raw.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Search;

use Illuminate\Support\Str;
use Teme\Contracts\Search\SearchHit;

final class Snippet
{
    /** Where ts_headline starts a match. */
    public const string START = "\u{E000}";

    /** Where ts_headline ends one. */
    public const string STOP = "\u{E001}";

    /** How many words a snippet with no match in the text shows. */
    private const int WORDS = 35;

    /**
     * The hit a headline makes: its text, and where its matches are. A match
     * only in the title leaves the text unmarked, so it shows the text's
     * first words instead.
     */
    public static function fromHeadline(string $contentId, string $raw): SearchHit
    {
        if (! str_contains($raw, self::START)) {
            return new SearchHit($contentId, Str::words(str_replace(self::STOP, '', $raw), self::WORDS, ' …'));
        }

        $text = '';
        $marks = [];

        foreach (explode(self::START, $raw) as $at => $piece) {
            // Before the first start there is no match; after each, the match runs to its stop.
            [$match, $rest] = $at === 0 ? ['', $piece] : array_pad(explode(self::STOP, $piece, 2), 2, '');

            if ($match !== '') {
                $marks[] = [mb_strlen($text), mb_strlen($match)];
            }

            $text .= $match.str_replace(self::STOP, '', $rest);
        }

        return new SearchHit($contentId, $text, $marks);
    }

    /**
     * A hit's snippet as safe HTML, its matches marked. A match that isn't
     * two whole numbers, lies outside the text or starts within an earlier
     * one is left unmarked.
     */
    public static function html(SearchHit $hit): string
    {
        $length = mb_strlen($hit->snippet);
        $html = '';
        $from = 0;
        /** @var array<array-key, mixed> $marks a plugin's engine's own, so nothing of their shape is taken for granted */
        $marks = $hit->marks;

        foreach ($marks as $mark) {
            [$start, $size] = is_array($mark) ? [$mark[0] ?? null, $mark[1] ?? null] : [null, null];

            if (! is_int($start) || ! is_int($size) || $start < $from || $size < 1 || $start + $size > $length) {
                continue;
            }

            $html .= e(mb_substr($hit->snippet, $from, $start - $from)).'<mark>'.e(mb_substr($hit->snippet, $start, $size)).'</mark>';
            $from = $start + $size;
        }

        return $html.e(mb_substr($hit->snippet, $from));
    }
}
