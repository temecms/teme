<?php

/**
 * Turns a release's markdown notes into an outline of plain text, never HTML (I-3329): the page
 * draws headings, paragraphs and items, so whatever GitHub returns cannot carry markup.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

final class ReleaseNotes
{
    /**
     * The notes as sections: `##` and `###` lines start one, `-` and `*` lines are its items, any other line joins its paragraph.
     *
     * @return list<array{heading: ?string, paragraphs: list<string>, items: list<string>}>
     */
    public static function outline(string $markdown): array
    {
        $sections = [];
        $heading = null;
        $paragraphs = [];
        $items = [];
        $lines = [];

        foreach (preg_split('/\R/', $markdown) ?: [] as $raw) {
            $line = trim($raw);

            if ($line === '') {
                self::endParagraph($lines, $paragraphs);

                continue;
            }

            if (preg_match('/^#{2,3}\s+(.*)$/', $line, $found) === 1) {
                self::endParagraph($lines, $paragraphs);

                if ($heading !== null || $paragraphs !== [] || $items !== []) {
                    $sections[] = ['heading' => $heading, 'paragraphs' => $paragraphs, 'items' => $items];
                }

                $heading = self::plain($found[1]);
                $paragraphs = [];
                $items = [];

                continue;
            }

            if (preg_match('/^[-*]\s+(.*)$/', $line, $found) === 1) {
                self::endParagraph($lines, $paragraphs);
                $items[] = self::plain($found[1]);

                continue;
            }

            $lines[] = self::plain($line);
        }

        self::endParagraph($lines, $paragraphs);

        if ($heading !== null || $paragraphs !== [] || $items !== []) {
            $sections[] = ['heading' => $heading, 'paragraphs' => $paragraphs, 'items' => $items];
        }

        return $sections;
    }

    /**
     * Closes the paragraph being read, if any.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $paragraphs
     */
    private static function endParagraph(array &$lines, array &$paragraphs): void
    {
        if ($lines !== []) {
            $paragraphs[] = implode(' ', $lines);
            $lines = [];
        }
    }

    /**
     * What one release brings, in the changelog's own words (issue 1918): its
     * opening words, then each heading's items, an item's first sentence apart
     * from the rest. The numbers of issues, which say nothing to a reader, go.
     *
     * @return array{intro: ?string, groups: list<array{heading: string, items: list<array{title: string, words: string}>}>}
     */
    public static function changes(string $markdown): array
    {
        $intro = null;
        $groups = [];

        foreach (self::outline($markdown) as $section) {
            if ($section['items'] === []) {
                $intro ??= $groups === [] && $section['paragraphs'] !== [] ? self::withoutIssues($section['paragraphs'][0]) : null;

                continue;
            }

            $groups[] = ['heading' => $section['heading'] ?? '', 'items' => array_map(self::item(...), $section['items'])];
        }

        return ['intro' => $intro, 'groups' => $groups];
    }

    /**
     * @return array{title: string, words: string}
     */
    private static function item(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+(?=[\p{Lu}“"])/u', self::withoutIssues($text), 2) ?: [];

        return ['title' => rtrim($parts[0] ?? '', '.'), 'words' => $parts[1] ?? ''];
    }

    /** The text without "(#12)" or "(#12, #34)", the space before it included. */
    private static function withoutIssues(string $text): string
    {
        return trim((string) preg_replace('/\s*\(#\d+(?:(?:,| and|, and)\s*#\d+)*\)/', '', $text));
    }

    /** The text with bold, italic marks and backticks removed and links reduced to their text. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);

        return trim(str_replace(['**', '__', '`'], '', $text));
    }
}
