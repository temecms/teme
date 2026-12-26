<?php

/**
 * One cell a list column returns for a row: plain text, a number, a badge
 * with a Status-pill tone, or (in a plugin area table only) a link to an
 * outside address.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Lists;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One cell a list column returns for a row: plain text, a number, a badge
 * with a Status-pill tone, or (in a plugin area table only) a link to an
 * outside address. Core draws it; markup is never interpreted.
 *
 * @since 1.0.0
 */
final readonly class Cell
{
    /** @since 1.0.0 */
    public const string TEXT = 'text';

    /** @since 1.0.0 */
    public const string NUMBER = 'number';

    /** @since 1.0.0 */
    public const string BADGE = 'badge';

    /**
     * An outside address drawn only in a plugin area's table: https, new tab.
     *
     * @since 1.9.0
     */
    public const string LINK = 'link';

    /**
     * Several small counts and icons, drawn only in a content list's column.
     *
     * @since 1.28.0
     */
    public const string GROUP = 'group';

    /**
     * An on/off switch, drawn only in a plugin area's table, which runs the
     * row's enable or disable.
     *
     * @since 1.37.0
     */
    public const string SWITCH = 'switch';

    /**
     * A moment, drawn only in a plugin area's table: how long ago it was, with
     * the date and time behind it.
     *
     * @since 1.39.0
     */
    public const string TIME = 'time';

    /**
     * Text a machine reads, such as a path or an address, drawn only in a
     * plugin area's table.
     *
     * @since 1.39.0
     */
    public const string CODE = 'code';

    /**
     * The most parts a group holds.
     *
     * @since 1.28.0
     */
    public const int MOST_PARTS = 5;

    /**
     * The tones a badge may take: the Status pill's.
     *
     * @since 1.0.0
     */
    public const array TONES = ['ok', 'neutral', 'info', 'warn', 'danger'];

    /**
     * @param  string|null  $href  the link's address when kind is link; null otherwise
     * @param  list<CellPart>  $parts  a group's parts
     *
     * @since 1.0.0
     */
    private function __construct(
        public string $kind,
        public string|int|float $value,
        public ?string $tone,
        /** @since 1.9.0 */
        public ?string $href = null,
        /** Whether the text is a content type's key, drawn as the type's name. @since 1.26.0 */
        public bool $isType = false,
        /** @since 1.28.0 */
        public array $parts = [],
    ) {}

    /**
     * Plain text, never HTML.
     *
     * @since 1.0.0
     */
    public static function text(string $text): self
    {
        return new self(self::TEXT, $text, null);
    }

    /**
     * A content type, by its key, such as `post`, for a text column: core
     * shows the type's name, "Post", in the site's own words. A key no type
     * has is shown as it is.
     *
     * @since 1.26.0
     */
    public static function type(string $key): self
    {
        return new self(self::TEXT, $key, null, null, true);
    }

    /**
     * A finite number for a numeric column.
     *
     * @throws InvalidArgumentException when the number is not finite
     *
     * @since 1.0.0
     */
    public static function number(int|float $number): self
    {
        if (! is_finite((float) $number)) {
            throw new InvalidArgumentException('A list cell number must be finite.');
        }

        return new self(self::NUMBER, $number, null);
    }

    /**
     * A badge label with one of the Status pill's tones.
     *
     * @throws InvalidArgumentException for an empty label or a tone not in TONES
     *
     * @since 1.0.0
     */
    public static function badge(string $label, string $tone = 'neutral'): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('A list cell badge needs a label.');
        }

        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("A list cell badge doesn’t know the tone [{$tone}].");
        }

        return new self(self::BADGE, $label, $tone);
    }

    /**
     * Whether the row is on, for an area table's column of kind `switch`. A
     * person who flips it runs the row's own enable or disable.
     *
     * @since 1.37.0
     */
    public static function onOff(bool $on): self
    {
        return new self(self::SWITCH, $on ? 1 : 0, null);
    }

    /**
     * A moment, for an area table's column of kind `time`: "3 hours ago", in
     * the reader's own language, and its date on the site's clock behind it.
     *
     * @since 1.39.0
     */
    public static function time(DateTimeImmutable $at): self
    {
        return new self(self::TIME, $at->getTimestamp(), null);
    }

    /**
     * Text a machine reads, such as `/feed.xml`, for an area table's column of
     * kind `code`.
     *
     * @since 1.39.0
     */
    public static function code(string $text): self
    {
        return new self(self::CODE, $text, null);
    }

    /**
     * Several counts and icons in one cell, in this order, for a content
     * list's column of kind `group`.
     *
     * @throws InvalidArgumentException for no part, or more than MOST_PARTS
     *
     * @since 1.28.0
     */
    public static function group(CellPart ...$parts): self
    {
        if ($parts === [] || count($parts) > self::MOST_PARTS) {
            throw new InvalidArgumentException('A list cell group holds 1 to 5 parts.');
        }

        return new self(self::GROUP, '', null, null, false, array_values($parts));
    }

    /**
     * Link text and an outside address for an area table column. Core draws
     * only a safe https address with no user or password; anything else
     * shows as no link.
     *
     * @throws InvalidArgumentException for empty text
     *
     * @since 1.9.0
     */
    public static function link(string $text, string $href): self
    {
        if ($text === '') {
            throw new InvalidArgumentException('A list cell link needs text.');
        }

        return new self(self::LINK, $text, null, $href);
    }
}
