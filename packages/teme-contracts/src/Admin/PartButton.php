<?php

/**
 * A button on a plugin's page: one that asks the plugin to do something, or one
 * that opens another of the plugin's pages.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A button beside a part's words.
 *
 * @since next
 */
final readonly class PartButton
{
    private function __construct(
        /** @since next */
        public string $label,
        /** @since next */
        public ?string $action = null,
        /** @since next */
        public string $value = '',
        /** @since next */
        public ?string $page = null,
        /** @since next */
        public string $question = '',
        /** @since next */
        public string $explanation = '',
    ) {}

    /**
     * Calls the area's pressed() with this action and value.
     *
     * @param  string  $action  2 to 40 lower-case letters, digits and hyphens
     * @param  string  $value  what it is about, such as a record's id; at most 191 characters
     *
     * @since next
     */
    public static function press(string $label, string $action, string $value = ''): self
    {
        return new self($label, $action, $value);
    }

    /**
     * Opens another page of the plugin.
     *
     * @param  string  $page  the id of one of the area's pages, or `settings`
     *
     * @since next
     */
    public static function open(string $label, string $page): self
    {
        return new self($label, page: $page);
    }

    /**
     * The same button, asking first: a question, and what happens after a yes.
     *
     * @since next
     */
    public function asking(string $question, string $explanation): self
    {
        return new self($this->label, $this->action, $this->value, $this->page, $question, $explanation);
    }
}
