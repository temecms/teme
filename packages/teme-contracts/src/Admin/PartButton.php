<?php

/**
 * A button on a plugin's page: one that asks the plugin to do something, or one
 * that opens another of the plugin's pages.
 *
 * @package Teme
 * @since   1.38.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * A button beside a part's words.
 *
 * @since 1.38.0
 */
final readonly class PartButton
{
    private function __construct(
        /** @since 1.38.0 */
        public string $label,
        /** @since 1.38.0 */
        public ?string $action = null,
        /** @since 1.38.0 */
        public string $value = '',
        /** @since 1.38.0 */
        public ?string $page = null,
        /** @since 1.38.0 */
        public string $question = '',
        /** @since 1.38.0 */
        public string $explanation = '',
    ) {}

    /**
     * Calls the area's pressed() with this action and value.
     *
     * @param  string  $action  2 to 40 lower-case letters, digits and hyphens
     * @param  string  $value  what it is about, such as a record's id; at most 191 characters
     *
     * @since 1.38.0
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
     * @since 1.38.0
     */
    public static function open(string $label, string $page): self
    {
        return new self($label, page: $page);
    }

    /**
     * The same button, asking first: a question, and what happens after a yes.
     *
     * @since 1.38.0
     */
    public function asking(string $question, string $explanation): self
    {
        return new self($this->label, $this->action, $this->value, $this->page, $question, $explanation);
    }
}
