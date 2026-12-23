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
     * What these releases bring, in the changelog's own words: the bold start
     * of each line under Added, in the order given, or of those under Fixed
     * when nothing was added.
     *
     * @param  list<string>  $notes  each release's notes, newest first
     *
     * @return list<string>
     */
    public static function headlines(array $notes, int $most = 5): array
    {
        foreach (['Added', 'Fixed'] as $wanted) {
            $found = [];

            foreach ($notes as $markdown) {
                $heading = '';

                foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
                    if (preg_match('/^#{2,3}\s+(.*)$/', trim($line), $title) === 1) {
                        $heading = $title[1];
                    } elseif (str_starts_with($heading, $wanted) && preg_match('/^[-*]\s+\*\*(.+?)\*\*/', trim($line), $bold) === 1) {
                        $found[] = rtrim(self::plain($bold[1]), '.,:;');
                    }
                }
            }

            if ($found !== []) {
                return array_slice(array_values(array_unique($found)), 0, $most);
            }
        }

        return [];
    }

    /** The text with bold, italic marks and backticks removed and links reduced to their text. */
    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);

        return trim(str_replace(['**', '__', '`'], '', $text));
    }
}
