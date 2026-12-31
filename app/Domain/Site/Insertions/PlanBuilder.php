<?php

/**
 * Maps each insertion to the top-level document index it is drawn before:
 * paragraphs, headings and blocks only count as top-level nodes, so a point
 * never falls inside a list, card, quote, table or code block.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions;

use Teme\Contracts\Insertions\ArticleFacts;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\Position;

final class PlanBuilder
{
    /**
     * @param  array<mixed>  $document
     * @param  list<Insertion>  $insertions
     */
    public static function for(array $document, ArticleFacts $facts, array $insertions): InsertionPlan
    {
        unset($facts);

        // Counted as DocumentRenderer counts them: every top-level node, one that isn't an array included.
        $content = array_values((array) ($document['content'] ?? []));
        $paragraphs = [];
        $lengths = [];
        $headings = [];
        $blocks = [];
        // Paragraph lengths are measured only when an insertion asks for a minimum.
        $measure = array_filter($insertions, fn (Insertion $insertion): bool => (int) ($insertion->at->args['min'] ?? 0) > 0) !== [];

        foreach ($content as $i => $node) {
            $type = is_array($node) ? ($node['type'] ?? null) : null;

            if (is_string($type)) {
                $blocks[$type][] = $i;
            }

            if ($type === 'paragraph') {
                $paragraphs[] = $i;
                $lengths[$i] = $measure ? self::textLength((array) $node) : 0;
            }

            if ($type === 'heading') {
                $headings[(int) ($node['attrs']['level'] ?? 2)][] = $i;
            }
        }

        $layout = ['paragraphs' => $paragraphs, 'lengths' => $lengths, 'headings' => $headings, 'blocks' => $blocks, 'end' => count($content)];
        /** @var array<int, list<string>> $at */
        $at = [];
        $drawn = [];

        foreach ($insertions as $insertion) {
            foreach (self::indexes($insertion->at, $layout) as $index) {
                $at[$index][] = $insertion->html;

                if (trim($insertion->html) !== '') {
                    $drawn[$insertion->key] = true;
                }
            }
        }

        ksort($at);

        return new InsertionPlan($at, drawn: array_map(strval(...), array_keys($drawn)));
    }

    /**
     * @param  array{paragraphs: list<int>, lengths: array<int, int>, headings: array<int, list<int>>, blocks: array<string, list<int>>, end: int}  $layout
     *
     * @return list<int>
     */
    private static function indexes(Position $at, array $layout): array
    {
        $n = (int) ($at->args['n'] ?? 0);
        $minLength = (int) ($at->args['min'] ?? 0);

        return match ($at->kind) {
            Position::BEFORE_CONTENT => [0],
            Position::AFTER_CONTENT => [$layout['end']],
            Position::AFTER_PARAGRAPH => self::paragraphAt(self::counted($layout, $minLength), $n, 1),
            Position::BEFORE_PARAGRAPH => self::paragraphAt(self::counted($layout, $minLength), $n, 0),
            Position::AFTER_PARAGRAPH_FROM_END => self::paragraphFromEnd(self::counted($layout, $minLength), $n, 1),
            Position::BEFORE_PARAGRAPH_FROM_END => self::paragraphFromEnd(self::counted($layout, $minLength), $n, 0),
            Position::EVERY_PARAGRAPHS => self::everyParagraphs($n, min((int) ($at->args['max'] ?? Position::EVERY_PARAGRAPHS_MAX), Position::EVERY_PARAGRAPHS_MAX), self::counted($layout, $minLength)),
            Position::BEFORE_HEADING => self::headingIndex($layout['headings'], (int) ($at->args['level'] ?? 2), (int) ($at->args['nth'] ?? 1), 0),
            Position::AFTER_HEADING => self::headingIndex($layout['headings'], (int) ($at->args['level'] ?? 2), (int) ($at->args['nth'] ?? 1), 1),
            Position::NEAR_END => count($layout['paragraphs']) >= 3 ? [(int) end($layout['paragraphs'])] : [],
            Position::BEFORE_BLOCK => self::blockAt($layout['blocks'], (string) ($at->args['type'] ?? ''), (int) ($at->args['nth'] ?? 1), 0),
            Position::AFTER_BLOCK => self::blockAt($layout['blocks'], (string) ($at->args['type'] ?? ''), (int) ($at->args['nth'] ?? 1), 1),
            default => [],
        };
    }

    /**
     * The top-level paragraphs of at least $minLength characters, in order.
     *
     * @param  array{paragraphs: list<int>, lengths: array<int, int>}  $layout
     *
     * @return list<int>
     */
    private static function counted(array $layout, int $minLength): array
    {
        return array_values(array_filter($layout['paragraphs'], fn (int $index): bool => $layout['lengths'][$index] >= $minLength));
    }

    /**
     * @param  list<int>  $paragraphs
     *
     * @return list<int>
     */
    private static function paragraphAt(array $paragraphs, int $n, int $after): array
    {
        if ($n < 1 || ! isset($paragraphs[$n - 1])) {
            return [];
        }

        return [$paragraphs[$n - 1] + $after];
    }

    /**
     * @param  list<int>  $paragraphs
     *
     * @return list<int>
     */
    private static function paragraphFromEnd(array $paragraphs, int $n, int $after): array
    {
        $position = count($paragraphs) - $n;

        if ($n < 1 || $position < 0) {
            return [];
        }

        return [$paragraphs[$position] + $after];
    }

    /**
     * @param  list<int>  $paragraphs
     *
     * @return list<int>
     */
    private static function everyParagraphs(int $n, int $max, array $paragraphs): array
    {
        if ($n < 1 || $max < 1) {
            return [];
        }

        $indexes = [];
        $drawn = 0;

        for ($k = $n; $k <= count($paragraphs) && $drawn < $max; $k += $n) {
            $indexes[] = $paragraphs[$k - 1] + 1;
            $drawn++;
        }

        return $indexes;
    }

    /**
     * @param  array<int, list<int>>  $headings
     *
     * @return list<int>
     */
    private static function headingIndex(array $headings, int $level, int $nth, int $after): array
    {
        $index = $headings[$level][$nth - 1] ?? null;

        if ($index === null) {
            return [];
        }

        return [$index + $after];
    }

    /**
     * @param  array<string, list<int>>  $blocks
     *
     * @return list<int>
     */
    private static function blockAt(array $blocks, string $type, int $nth, int $after): array
    {
        $index = self::blocksOf($blocks, $type)[$nth - 1] ?? null;

        if ($nth < 1 || $index === null) {
            return [];
        }

        return [$index + $after];
    }

    /**
     * The top-level indexes of the blocks a position's type names, in order. `list`, `quote` and `code`
     * name several editor nodes or one; any other name is the node type or the card's name itself.
     *
     * @param  array<string, list<int>>  $blocks
     *
     * @return list<int>
     */
    private static function blocksOf(array $blocks, string $type): array
    {
        $nodes = match ($type) {
            'list' => ['bulletList', 'orderedList', 'taskList'],
            'quote' => ['blockquote'],
            'code' => ['codeBlock'],
            default => [$type],
        };

        $indexes = [];

        foreach ($nodes as $node) {
            foreach ($blocks[$node] ?? [] as $index) {
                $indexes[] = $index;
            }
        }

        sort($indexes);

        return $indexes;
    }

    /**
     * The characters of text a paragraph holds, its marks and children included, the spaces at its ends not counted.
     *
     * @param  array<mixed>  $node
     */
    private static function textLength(array $node): int
    {
        return mb_strlen(trim(self::plainText($node)));
    }

    /** @param  array<mixed>  $node */
    private static function plainText(array $node): string
    {
        $text = is_string($node['text'] ?? null) ? $node['text'] : '';

        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                $text .= self::plainText($child);
            }
        }

        return $text;
    }
}
