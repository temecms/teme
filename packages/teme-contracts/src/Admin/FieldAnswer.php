<?php

/**
 * What a plugin answers when a person presses the button beside one of its fields:
 * one plain sentence, and whether it is good news.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * One sentence shown under the field whose button was pressed, as plain text, at
 * most 300 characters. Never put a secret in it.
 *
 * @since next
 */
final readonly class FieldAnswer
{
    private function __construct(
        /** @since next */
        public bool $good,
        /** @since next */
        public string $text,
    ) {}

    /**
     * It worked, such as "Connected as Ada."
     *
     * @since next
     */
    public static function good(string $text): self
    {
        return new self(true, $text);
    }

    /**
     * It didn't, and why, such as "That key was refused."
     *
     * @since next
     */
    public static function bad(string $text): self
    {
        return new self(false, $text);
    }
}
