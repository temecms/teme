<?php

/**
 * The words a model proposes, as a document: plain paragraphs (blank-line
 * separated) become paragraph blocks, and a Teme document given as JSON is
 * taken as it is, then held to the schema by the same checks as any save.
 * A change in plain paragraphs puts them in the item's paragraph blocks in
 * order and leaves every other block where it stands.
 *
 * @package Teme
 * @since   next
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
     * The item's document with the text put in: a Teme document replaces it
     * whole; plain paragraphs replace its paragraph blocks, in order, extra
     * ones coming after the last, and blocks of any other kind stay.
     *
     * @param  array<mixed>  $base  the item's working document
     *
     * @return array<string, mixed>
     */
    public static function into(array $base, string $text): array
    {
        $given = self::given($text);

        if ($given !== null) {
            return $given;
        }

        $paragraphs = self::paragraphs($text);
        $content = array_values(is_array($base['content'] ?? null) ? $base['content'] : []);
        $result = [];
        $lastSlot = null;

        foreach ($content as $block) {
            if (! is_array($block) || ($block['type'] ?? null) !== 'paragraph') {
                $result[] = $block;

                continue;
            }

            if ($paragraphs !== []) {
                $result[] = self::paragraph((string) array_shift($paragraphs));
                $lastSlot = count($result);
            }
        }

        // What did not fit in a slot follows the last paragraph, or the end.
        $extra = array_map(self::paragraph(...), $paragraphs);
        array_splice($result, $lastSlot ?? count($result), 0, $extra);

        return ['type' => 'doc', 'content' => $result];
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

        return array_values(array_filter(array_map(fn (string $part): string => trim((string) preg_replace('/\s*\R\s*/u', ' ', $part)), $parts), fn (string $part): bool => $part !== ''));
    }

    /**
     * @return array<string, mixed>
     */
    private static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    }
}
