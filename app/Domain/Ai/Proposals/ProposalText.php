<?php

/**
 * The words a model proposes, as a document: plain paragraphs (blank-line
 * separated) become paragraph blocks, and a Teme document given as JSON is
 * taken as it is, then held to the schema by the same checks as any save.
 * A change in plain paragraphs puts them in the item's paragraph blocks in
 * order and leaves every other block, and every paragraph it sent nothing
 * for, where it stands; a paragraph whose words are unchanged keeps its marks.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals;

final class ProposalText
{
    /** The most words a proposal's body may hold. */
    public const int MOST_CHARACTERS = 60_000;

    /**
     * A new document from the text.
     *
     * @return array<string, mixed>
     */
    public static function document(string $text): array
    {
        return self::given($text) ?? ['type' => 'doc', 'content' => array_map(self::paragraph(...), self::paragraphs($text))];
    }

    /**
     * The item's document with the text put in: plain paragraphs replace its
     * paragraph blocks, in order, extra ones coming after the last; blocks of
     * any other kind, and paragraphs past the ones sent, stay as they are, and
     * a paragraph sent with the words it already has keeps its marks. A change
     * can not replace the whole document, so a Teme document gives null.
     *
     * @param  array<mixed>  $base  the item's working document
     *
     * @return array<string, mixed>|null
     */
    public static function into(array $base, string $text): ?array
    {
        if (self::given($text) !== null) {
            return null;
        }

        $paragraphs = self::paragraphs($text);
        $content = array_values(is_array($base['content'] ?? null) ? $base['content'] : []);
        $result = [];
        $lastSlot = null;

        foreach ($content as $block) {
            if (! is_array($block) || ($block['type'] ?? null) !== 'paragraph' || self::wordsOf($block) === '') {
                $result[] = $block;

                continue;
            }

            if ($paragraphs === []) {
                $result[] = $block;

                continue;
            }

            $new = (string) array_shift($paragraphs);
            $result[] = self::wordsOf($block) === $new ? $block : self::paragraph($new);
            $lastSlot = count($result);
        }

        // What did not fit in a slot follows the last paragraph, or the end.
        $extra = array_map(self::paragraph(...), $paragraphs);
        array_splice($result, $lastSlot ?? count($result), 0, $extra);

        return ['type' => 'doc', 'content' => $result];
    }

    /**
     * The item's paragraphs a change can replace, in order: the top-level
     * paragraph blocks that hold words, as the words `into` matches them by.
     * Empty paragraphs are not counted.
     *
     * @param  array<mixed>  $document
     *
     * @return list<string>
     */
    public static function slots(array $document): array
    {
        $slots = [];

        foreach (is_array($document['content'] ?? null) ? $document['content'] : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'paragraph' && self::wordsOf($block) !== '') {
                $slots[] = self::wordsOf($block);
            }
        }

        return $slots;
    }

    /**
     * The text as a Teme document when it is one, else null.
     *
     * @return array<string, mixed>|null
     */
    private static function given(string $text): ?array
    {
        $trimmed = trim($text);

        if (! str_starts_with($trimmed, '{')) {
            return null;
        }

        $decoded = json_decode($trimmed, true);

        return is_array($decoded) && ($decoded['type'] ?? null) === 'doc' ? $decoded : null;
    }

    /**
     * @return list<string>
     */
    private static function paragraphs(string $text): array
    {
        $parts = preg_split('/\R{2,}/u', trim($text)) ?: [];

        return array_values(array_filter(array_map(fn (string $part): string => trim((string) preg_replace('/\s+/u', ' ', $part)), $parts), fn (string $part): bool => $part !== ''));
    }

    /**
     * The words of a paragraph block, its text nodes joined (any other inline
     * node, a line break among them, as a space), all whitespace collapsed.
     *
     * @param  array<mixed>  $block
     */
    private static function wordsOf(array $block): string
    {
        $words = '';

        foreach (is_array($block['content'] ?? null) ? $block['content'] : [] as $node) {
            $words .= is_array($node) && is_string($node['text'] ?? null) ? $node['text'] : ' ';
        }

        return trim((string) preg_replace('/\s+/u', ' ', $words));
    }

    /**
     * @return array<string, mixed>
     */
    private static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    }
}
