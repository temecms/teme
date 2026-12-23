<?php

/**
 * One part of a grouped list cell: an icon with a count, or an icon alone.
 *
 * @package Teme
 * @since   1.28.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Lists;

use InvalidArgumentException;

/**
 * One part of a grouped list cell (Cell::group()): an icon with a count, or
 * an icon alone. Core draws it small, in a row with the others; its label
 * is the tooltip and what a screen reader hears. A count of 0 is drawn
 * quietly, whatever its tone.
 *
 * @since 1.28.0
 */
final readonly class CellPart
{
    /**
     * The icons a part may show, by their Lucide names.
     *
     * @since 1.28.0
     */
    public const array ICONS = ['link', 'external-link', 'arrow-down-left', 'arrow-up-right', 'globe', 'triangle-alert', 'check', 'clock', 'eye', 'heart', 'image', 'message-square', 'star'];

    private function __construct(
        public ?int $count,
        public string $icon,
        public string $label,
        public string $tone,
        public ?string $record,
        public ?string $recordId,
    ) {}

    /**
     * An icon with a count, such as the links in to a post.
     *
     * @param  int  $count  0 or more
     * @param  string  $icon  one of ICONS
     * @param  string  $label  the whole thing in words, the count included: "12 links in from other posts"
     * @param  string  $tone  one of Cell::TONES
     *
     * @throws InvalidArgumentException for a count below 0, an unknown icon or tone, or an empty label
     *
     * @since 1.28.0
     */
    public static function count(int $count, string $icon, string $label, string $tone = 'neutral'): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException('A cell part’s count can’t be below 0.');
        }

        return self::made($count, $icon, $label, $tone);
    }

    /**
     * An icon alone, such as a warning.
     *
     * @param  string  $icon  one of ICONS
     * @param  string  $label  what it means, in words: "No other post links here"
     * @param  string  $tone  one of Cell::TONES
     *
     * @throws InvalidArgumentException for an unknown icon or tone, or an empty label
     *
     * @since 1.28.0
     */
    public static function icon(string $icon, string $label, string $tone = 'neutral'): self
    {
        return self::made(null, $icon, $label, $tone);
    }

    /**
     * The same part, opening one record of the plugin's own area. It opens
     * nothing for a person who may not open the area.
     *
     * @param  string  $record  the record's id in the manifest's `area.records`
     * @param  string  $id  the row's ID, 1 to 64 characters
     *
     * @throws InvalidArgumentException for an empty record, or an ID outside 1 to 64 characters
     *
     * @since 1.28.0
     */
    public function opens(string $record, string $id): self
    {
        if ($record === '' || $id === '' || strlen($id) > 64) {
            throw new InvalidArgumentException('A cell part opens a record by its kind and an ID of 1 to 64 characters.');
        }

        return new self($this->count, $this->icon, $this->label, $this->tone, $record, $id);
    }

    private static function made(?int $count, string $icon, string $label, string $tone): self
    {
        if (! in_array($icon, self::ICONS, true)) {
            throw new InvalidArgumentException("A cell part doesn’t know the icon [{$icon}].");
        }

        if (! in_array($tone, Cell::TONES, true)) {
            throw new InvalidArgumentException("A cell part doesn’t know the tone [{$tone}].");
        }

        if (trim($label) === '') {
            throw new InvalidArgumentException('A cell part needs a label.');
        }

        return new self($count, $icon, $label, $tone, null, null);
    }
}
