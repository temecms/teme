<?php

/**
 * One editorial stage of a plugin: a kind of draft it names, such as "Fact
 * check".
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * One editorial stage of a plugin: a kind of draft it names, such as "Fact
 * check". Teme keeps it on the item as `{code}:{key}`.
 *
 * @since 1.42.0
 */
final readonly class EditorialStage
{
    /**
     * @param  string  $key  2 to 32 lower-case letters, digits and hyphens, starting with a letter; it stays the same when the label changes
     * @param  string  $label  what people see, 1 to 40 characters
     * @param  string  $tone  neutral, info or warn
     * @param  int  $order  0 to 10000; the lowest comes first in menus and filters
     * @param  string|null  $permission  the id of one of the plugin's own declared permissions a person needs to move a draft here; null for anyone who may edit the draft
     *
     * @since 1.42.0
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $tone = 'neutral',
        public int $order = 1000,
        public ?string $permission = null,
    ) {}
}
