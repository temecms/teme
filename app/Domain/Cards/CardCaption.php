<?php

/**
 * A card's caption: plain words, as every caption was before, or one line of
 * rich text whose words may be bold, italic or linked (issue 986), stored as
 * a small Tiptap document like the body (rule 7) and drawn, read and searched
 * by the body's own rules. Photo credits keep their links this way.
 *
 * @package Teme
 * @since   1.19.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards;

use App\Domain\Cards\Exceptions\InvalidDocumentException;
use Illuminate\Validation\ValidationException;

final class CardCaption
{
    /** The most characters a caption's words may hold. */
    public const int MOST_CHARACTERS = 2000;

    /** The marks a caption's words may carry. */
    public const array MARKS = ['bold', 'italic', 'link'];

    /** The nodes inside its one paragraph. */
    private const array INLINE = ['text', 'hardBreak'];

    /**
     * Returns when $value is a caption that fits: null, a string of at most
     * MOST_CHARACTERS, or one paragraph of text with only MARKS; throws a
     * ValidationException under $key otherwise.
     */
    public static function check(mixed $value, string $key = 'caption'): void
    {
        if ($value === null) {
            return;
        }

        if (is_string($value)) {
            if (mb_strlen($value) > self::MOST_CHARACTERS) {
                throw ValidationException::withMessages([$key => __('A caption can be at most :most characters.', ['most' => number_format(self::MOST_CHARACTERS)])]);
            }

            return;
        }

        if (! is_array($value) || ($value['type'] ?? null) !== 'doc' || ! is_array($value['content'] ?? null)) {
            throw ValidationException::withMessages([$key => __('This caption isn’t in a form Teme can save.')]);
        }

        $paragraphs = array_values($value['content']);

        if (count($paragraphs) > 1 || (isset($paragraphs[0]) && ($paragraphs[0]['type'] ?? null) !== 'paragraph')) {
            throw ValidationException::withMessages([$key => __('A caption is one line of text.')]);
        }

        foreach ((array) ($paragraphs[0]['content'] ?? []) as $node) {
            $type = is_array($node) ? ($node['type'] ?? null) : null;

            if (! in_array($type, self::INLINE, true)) {
                throw ValidationException::withMessages([$key => __('A caption is one line of text.')]);
            }

            foreach ((array) ($node['marks'] ?? []) as $mark) {
                $name = is_array($mark) ? ($mark['type'] ?? null) : null;

                if (! in_array($name, self::MARKS, true)) {
                    throw ValidationException::withMessages([$key => __('A caption’s words can be bold, italic or a link, not “:mark”.', ['mark' => is_string($name) ? $name : '?'])]);
                }
            }
        }

        try {
            app(DocumentValidator::class)->validate($value);
        } catch (InvalidDocumentException $exception) {
            throw ValidationException::withMessages([$key => $exception->getMessage()]);
        }

        if (mb_strlen(self::text($value)) > self::MOST_CHARACTERS) {
            throw ValidationException::withMessages([$key => __('A caption can be at most :most characters.', ['most' => number_format(self::MOST_CHARACTERS)])]);
        }
    }

    /**
     * Its HTML for inside a <figcaption>, with no paragraph around it: a
     * string escaped, rich text drawn by the body's renderer, its links
     * resolved in the page's context; '' when it has no words.
     */
    public static function html(mixed $value, RenderContext $context): string
    {
        if (is_string($value)) {
            return e(trim($value));
        }

        // Drawn from its first paragraph's text and line breaks with the
        // caption's marks only, whatever was stored, so a draft saved
        // unfinished can never put another node or mark on the page.
        $value = is_array($value) ? self::of(array_values(array_filter(self::inline($value), 'is_array'))) : null;

        if ($value === null) {
            return '';
        }

        $html = trim(CardProse::html($value, $context));

        return (string) preg_replace('~^<p[^>]*>(.*)</p>$~s', '$1', $html);
    }

    /**
     * Its words on one line, '' when it has none.
     */
    public static function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        return is_array($value) ? trim(CardProse::text($value)) : '';
    }

    /**
     * What its links lead to by ID; none for plain words.
     *
     * @return list<CardReference>
     */
    public static function references(mixed $value): array
    {
        return is_array($value) ? CardProse::references($value) : [];
    }

    /**
     * Rich text of these inline nodes (text with marks, line breaks), or null
     * when they hold no words.
     *
     * @param  list<array<string, mixed>>  $nodes
     *
     * @return array{type: string, content: list<array<string, mixed>>}|null
     */
    public static function of(array $nodes): ?array
    {
        $kept = [];

        foreach ($nodes as $node) {
            if (! in_array($node['type'] ?? null, self::INLINE, true)) {
                continue;
            }

            // Only the marks a caption may carry; the words of the rest stay.
            $marks = array_values(array_filter((array) ($node['marks'] ?? []), fn (mixed $mark): bool => is_array($mark) && in_array($mark['type'] ?? null, self::MARKS, true)));
            unset($node['marks']);
            $kept[] = $marks === [] ? $node : [...$node, 'marks' => $marks];
        }

        $caption = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $kept]]];

        return self::text($caption) === '' ? null : $caption;
    }

    /**
     * The inline nodes of a caption, for a paragraph of its own: its words
     * as one text node when it is plain, its marked nodes when it is rich.
     *
     * @param  string|array<string, mixed>  $value
     *
     * @return list<array<string, mixed>>
     */
    public static function inline(string|array $value): array
    {
        if (is_string($value)) {
            return trim($value) === '' ? [] : [['type' => 'text', 'text' => $value]];
        }

        return array_values((array) ((((array) ($value['content'] ?? []))[0] ?? [])['content'] ?? []));
    }
}
