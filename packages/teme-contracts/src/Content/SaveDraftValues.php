<?php

/**
 * The title and fields of an item about to be saved, as a BeforeSaveChange
 * listener reads them and hands back its changed copy.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * The title and fields of an item about to be saved. A BeforeSaveChange
 * listener returns a copy with what it changed, made by withTitle() and
 * withField(); the values it returns are then checked by core as any save is.
 *
 * @since next
 */
final readonly class SaveDraftValues
{
    /**
     * @param  string  $title  the title as it would be saved
     * @param  array<string, mixed>  $fields  the fields as they would be saved, by field key
     *
     * @since next
     */
    public function __construct(
        public string $title,
        public array $fields,
    ) {}

    /**
     * Returns a copy with this title.
     *
     * @since next
     */
    public function withTitle(string $title): self
    {
        return new self($title, $this->fields);
    }

    /**
     * Returns a copy with this field's value set.
     *
     * @since next
     */
    public function withField(string $key, mixed $value): self
    {
        return new self($this->title, [...$this->fields, $key => $value]);
    }
}
