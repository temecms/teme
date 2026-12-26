<?php

/**
 * A value on a plugin's page that leads to one of the site's own items in the
 * editor, for a person who may edit it.
 *
 * @package Teme
 * @since   1.38.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * Words that open an item in the editor. For someone who may not edit it, they are
 * words alone.
 *
 * @since 1.38.0
 */
final readonly class PartLink
{
    private function __construct(
        /** @since 1.38.0 */
        public string $text,
        /** @since 1.38.0 */
        public string $itemId,
    ) {}

    /**
     * To an item, by its ID.
     *
     * @since 1.38.0
     */
    public static function toItem(string $text, string $itemId): self
    {
        return new self($text, $itemId);
    }
}
