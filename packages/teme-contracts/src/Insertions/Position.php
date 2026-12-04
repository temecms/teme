<?php

/**
 * Where an insertion sits among an article's top-level blocks: before or after
 * the content, after a paragraph, every N paragraphs, beside a heading, or
 * near the end.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Insertions;

use InvalidArgumentException;

/**
 * Where an insertion sits among an article's top-level blocks: before or
 * after the content, after a paragraph, every N paragraphs, beside a
 * heading, or near the end. Core maps each to an index; a position the
 * article does not reach draws nothing.
 *
 * @since 1.0.0
 */
final class Position
{
    /** @since 1.0.0 */
    public const string BEFORE_CONTENT = 'before_content';

    /** @since 1.0.0 */
    public const string AFTER_CONTENT = 'after_content';

    /** @since 1.0.0 */
    public const string AFTER_PARAGRAPH = 'after_paragraph';

    /** @since 1.0.0 */
    public const string EVERY_PARAGRAPHS = 'every_paragraphs';

    /** @since 1.0.0 */
    public const string BEFORE_HEADING = 'before_heading';

    /** @since 1.0.0 */
    public const string AFTER_HEADING = 'after_heading';

    /** @since 1.0.0 */
    public const string NEAR_END = 'near_end';

    /** Before the nth paragraph, counted from the first. @since 1.14.0 */
    public const string BEFORE_PARAGRAPH = 'before_paragraph';

    /** Before the nth paragraph, counted from the last. @since 1.14.0 */
    public const string BEFORE_PARAGRAPH_FROM_END = 'before_paragraph_from_end';

    /** After the nth paragraph, counted from the last. @since 1.14.0 */
    public const string AFTER_PARAGRAPH_FROM_END = 'after_paragraph_from_end';

    /** Before the nth top-level block of a type. @since 1.14.0 */
    public const string BEFORE_BLOCK = 'before_block';

    /** After the nth top-level block of a type. @since 1.14.0 */
    public const string AFTER_BLOCK = 'after_block';

    /**
     * The most times one everyParagraphs insertion is drawn in an article; a
     * larger ceiling is held to this.
     *
     * @since 1.0.0
     */
    public const int EVERY_PARAGRAPHS_MAX = 10;

    /**
     * @param  array{n?: int, max?: int, min?: int, level?: int, nth?: int, type?: string}  $args
     */
    private function __construct(
        public readonly string $kind,
        public readonly array $args = [],
    ) {}

    /** @since 1.0.0 */
    public static function beforeContent(): self
    {
        return new self(self::BEFORE_CONTENT);
    }

    /** @since 1.0.0 */
    public static function afterContent(): self
    {
        return new self(self::AFTER_CONTENT);
    }

    /**
     * After the $n-th paragraph of at least $minLength characters; the
     * shorter paragraphs are not counted.
     *
     * @since 1.0.0
     * @since 1.14.0 Takes $minLength.
     */
    public static function afterParagraph(int $n, int $minLength = 0): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('afterParagraph needs a positive paragraph number.');
        }

        self::minimumArgs($minLength);

        return new self(self::AFTER_PARAGRAPH, ['n' => $n, 'min' => $minLength]);
    }

    /**
     * Before the $n-th paragraph of at least $minLength characters. Unlike
     * beforeContent(), it can follow a picture or a heading that opens the
     * article.
     *
     * @since 1.14.0
     */
    public static function beforeParagraph(int $n, int $minLength = 0): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('beforeParagraph needs a positive paragraph number.');
        }

        self::minimumArgs($minLength);

        return new self(self::BEFORE_PARAGRAPH, ['n' => $n, 'min' => $minLength]);
    }

    /**
     * After the $n-th paragraph counted from the end, 1 being the last, of at
     * least $minLength characters.
     *
     * @since 1.14.0
     */
    public static function afterParagraphFromEnd(int $n, int $minLength = 0): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('afterParagraphFromEnd needs a positive paragraph number.');
        }

        self::minimumArgs($minLength);

        return new self(self::AFTER_PARAGRAPH_FROM_END, ['n' => $n, 'min' => $minLength]);
    }

    /**
     * Before the $n-th paragraph counted from the end, 1 being the last, of
     * at least $minLength characters.
     *
     * @since 1.14.0
     */
    public static function beforeParagraphFromEnd(int $n, int $minLength = 0): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('beforeParagraphFromEnd needs a positive paragraph number.');
        }

        self::minimumArgs($minLength);

        return new self(self::BEFORE_PARAGRAPH_FROM_END, ['n' => $n, 'min' => $minLength]);
    }

    /**
     * Before the $nth top-level block of a type, the first by default. A
     * type is `list` (a bulleted, numbered or task list), `table`, `quote` (a
     * blockquote), `code` (a code block), or a card's name such as `image`,
     * `gallery`, `video` or `embed`. A type the article lacks draws nothing.
     *
     * @since 1.14.0
     */
    public static function beforeBlock(string $type, int $nth = 1): self
    {
        self::blockArgs($type, $nth);

        return new self(self::BEFORE_BLOCK, ['type' => $type, 'nth' => $nth]);
    }

    /**
     * After the $nth top-level block of a type, the first by default; the
     * types are those of beforeBlock(). Image N is afterBlock('image', N).
     *
     * @since 1.14.0
     */
    public static function afterBlock(string $type, int $nth = 1): self
    {
        self::blockArgs($type, $nth);

        return new self(self::AFTER_BLOCK, ['type' => $type, 'nth' => $nth]);
    }

    /**
     * Every $n paragraphs, at most $max times, and never more than
     * EVERY_PARAGRAPHS_MAX. With $minLength, only paragraphs of at least that
     * many characters are counted.
     *
     * @since 1.0.0
     * @since 1.14.0 Takes $minLength.
     */
    public static function everyParagraphs(int $n, int $max = self::EVERY_PARAGRAPHS_MAX, int $minLength = 0): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('everyParagraphs needs a positive step.');
        }

        if ($max < 1) {
            throw new InvalidArgumentException('everyParagraphs needs a positive ceiling.');
        }

        self::minimumArgs($minLength);

        return new self(self::EVERY_PARAGRAPHS, ['n' => $n, 'max' => min($max, self::EVERY_PARAGRAPHS_MAX), 'min' => $minLength]);
    }

    /** @since 1.0.0 */
    public static function beforeHeading(int $level, int $nth = 1): self
    {
        self::headingArgs($level, $nth);

        return new self(self::BEFORE_HEADING, ['level' => $level, 'nth' => $nth]);
    }

    /** @since 1.0.0 */
    public static function afterHeading(int $level, int $nth = 1): self
    {
        self::headingArgs($level, $nth);

        return new self(self::AFTER_HEADING, ['level' => $level, 'nth' => $nth]);
    }

    /** @since 1.0.0 */
    public static function nearEnd(): self
    {
        return new self(self::NEAR_END);
    }

    private static function minimumArgs(int $minLength): void
    {
        if ($minLength < 0) {
            throw new InvalidArgumentException('A minimum paragraph length is 0 characters or more.');
        }
    }

    private static function blockArgs(string $type, int $nth): void
    {
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9-]{0,63}$/', $type) !== 1) {
            throw new InvalidArgumentException("A block type [{$type}] isn't one.");
        }

        if ($nth < 1) {
            throw new InvalidArgumentException('A block index needs a positive nth.');
        }
    }

    private static function headingArgs(int $level, int $nth): void
    {
        if ($level < 1 || $level > 6) {
            throw new InvalidArgumentException('A heading level is 1 to 6.');
        }

        if ($nth < 1) {
            throw new InvalidArgumentException('A heading index needs a positive nth.');
        }
    }
}
