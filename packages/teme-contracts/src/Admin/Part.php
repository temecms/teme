<?php

/**
 * One ready-made part of a plugin's page, which Teme draws: a heading, bars, names
 * and values, a picture, one of the page's own blocks, and what arranges them.
 *
 * @package Teme
 * @since   1.38.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

use InvalidArgumentException;

/**
 * A part of a page. Every word is plain text: Teme never reads markup in it, and
 * shortens what is too long. A part that holds others, sideBySide(), tabs() or
 * fold(), can't stand inside another that does.
 *
 * @since 1.38.0
 */
final readonly class Part
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{title: string, parts: list<Part>}>  $inside  what a part that holds others holds
     */
    private function __construct(
        /** @since 1.38.0 */
        public string $kind,
        /** @since 1.38.0 */
        public array $data = [],
        /** @since 1.38.0 */
        public array $inside = [],
    ) {}

    /**
     * A heading, and maybe a sentence under it.
     *
     * @since 1.38.0
     */
    public static function heading(string $title, string $text = ''): self
    {
        return new self('heading', ['title' => $title, 'text' => $text]);
    }

    /**
     * A quiet line, such as when something was counted.
     *
     * @since 1.38.0
     */
    public static function small(string $text): self
    {
        return new self('small', ['text' => $text]);
    }

    /**
     * A box with a title and a sentence, and maybe a button beside them.
     *
     * @since 1.38.0
     */
    public static function text(string $title, string $text, ?PartButton $button = null): self
    {
        return new self('text', ['title' => $title, 'text' => $text, 'button' => $button]);
    }

    /**
     * Values out of a whole, each as a bar.
     *
     * @throws InvalidArgumentException for no bar, or more than 12
     *
     * @since 1.38.0
     */
    public static function bars(string $title, PartBar ...$bars): self
    {
        if ($bars === [] || count($bars) > 12) {
            throw new InvalidArgumentException('Bars need 1 to 12 of them.');
        }

        return new self('bars', ['title' => $title, 'bars' => array_values($bars)]);
    }

    /**
     * Names and their values, such as "It took" and "4 seconds".
     *
     * @param  array<string, string|PartLink>  $values  each value by its name, 1 to 30
     *
     * @throws InvalidArgumentException for none, or more than 30
     *
     * @since 1.38.0
     */
    public static function values(string $title, array $values): self
    {
        if ($values === [] || count($values) > 30) {
            throw new InvalidArgumentException('Names and values need 1 to 30 of them.');
        }

        return new self('values', ['title' => $title, 'values' => $values]);
    }

    /**
     * A picture from the plugin's package, which the page's `pictures` in the manifest names.
     *
     * @param  string  $alt  what it shows, for someone who can't see it
     *
     * @since 1.38.0
     */
    public static function picture(string $path, string $alt): self
    {
        return new self('picture', ['path' => $path, 'alt' => $alt]);
    }

    /**
     * Text to copy, with a button that does.
     *
     * @since 1.38.0
     */
    public static function copy(string $title, string $text): self
    {
        return new self('copy', ['title' => $title, 'text' => $text]);
    }

    /**
     * What stands where there is nothing to show yet, and maybe the button that starts it.
     *
     * @since 1.38.0
     */
    public static function nothingYet(string $title, string $text, ?PartButton $button = null): self
    {
        return new self('nothing-yet', ['title' => $title, 'text' => $text, 'button' => $button]);
    }

    /**
     * One of the blocks the page declares in the manifest, by its id: its figures, its
     * chart or its table, loaded and drawn as on any page.
     *
     * @since 1.38.0
     */
    public static function block(string $id): self
    {
        return new self('block', ['id' => $id]);
    }

    /**
     * Two or three columns, one under another on a phone.
     *
     * @param  list<Part>  ...$columns
     *
     * @throws InvalidArgumentException for one column, or more than three
     *
     * @since 1.38.0
     */
    public static function sideBySide(array ...$columns): self
    {
        if (count($columns) < 2 || count($columns) > 3) {
            throw new InvalidArgumentException('Two or three columns stand side by side.');
        }

        return new self('side-by-side', [], array_values(array_map(fn (array $parts): array => ['title' => '', 'parts' => $parts], $columns)));
    }

    /**
     * Tabs inside the page, for two to six views of one thing. A page of its own
     * belongs in the area's `pages` instead.
     *
     * @param  string  $label  what the tabs choose between, for someone who can't see them
     * @param  array<string, list<Part>>  $tabs  each tab's parts by its name
     *
     * @throws InvalidArgumentException for one tab, or more than six
     *
     * @since 1.38.0
     */
    public static function tabs(string $label, array $tabs): self
    {
        if (count($tabs) < 2 || count($tabs) > 6) {
            throw new InvalidArgumentException('A page has two to six tabs inside it.');
        }

        return new self('tabs', ['label' => $label], array_map(fn (string|int $title, array $parts): array => ['title' => (string) $title, 'parts' => $parts], array_keys($tabs), array_values($tabs)));
    }

    /**
     * Parts behind a title, shut until somebody opens it.
     *
     * @throws InvalidArgumentException for none
     *
     * @since 1.38.0
     */
    public static function fold(string $title, Part ...$parts): self
    {
        if ($parts === []) {
            throw new InvalidArgumentException('A fold needs something in it.');
        }

        return new self('fold', [], [['title' => $title, 'parts' => array_values($parts)]]);
    }
}
