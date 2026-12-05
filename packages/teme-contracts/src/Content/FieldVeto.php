<?php

/**
 * A BeforeSave listener's refusal aimed at one field, shown beside that
 * field in the editor.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * A BeforeSave listener's refusal aimed at one field: it refuses the save as
 * a Veto does, and its one sentence is shown beside that field, or beside
 * the title when $field is `title`.
 *
 * @since next
 */
final readonly class FieldVeto
{
    /**
     * @param  string  $field  the field's key, or `title`
     * @param  string  $reason  one sentence for the person, shown beside the field
     *
     * @since next
     */
    public function __construct(
        public string $field,
        public string $reason,
    ) {}
}
