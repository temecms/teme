<?php

/**
 * A value on a plugin's page that leads to one of the site's own items in the
 * editor, for a person who may edit it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * Words that open an item in the editor. For someone who may not edit it, they are
 * words alone.
 *
 * @since next
 */
final readonly class PartLink
{
    private function __construct(
        /** @since next */
        public string $text,
        /** @since next */
        public string $itemId,
    ) {}

    /**
     * To an item, by its ID.
     *
     * @since next
     */
    public static function toItem(string $text, string $itemId): self
    {
        return new self($text, $itemId);
    }
}
