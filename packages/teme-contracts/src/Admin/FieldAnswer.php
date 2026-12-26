<?php

/**
 * What a plugin answers when a person presses the button beside one of its fields:
 * one plain sentence, and whether it is good news.
 *
 * @package Teme
 * @since   1.37.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * One sentence shown under the field whose button was pressed, as plain text, at
 * most 300 characters. Never put a secret in it.
 *
 * @since 1.37.0
 */
final readonly class FieldAnswer
{
    private function __construct(
        /** @since 1.37.0 */
        public bool $good,
        /** @since 1.37.0 */
        public string $text,
    ) {}

    /**
     * It worked, such as "Connected as Ada."
     *
     * @since 1.37.0
     */
    public static function good(string $text): self
    {
        return new self(true, $text);
    }

    /**
     * It didn't, and why, such as "That key was refused."
     *
     * @since 1.37.0
     */
    public static function bad(string $text): self
    {
        return new self(false, $text);
    }
}
