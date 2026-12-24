<?php

/**
 * One of the people who write for the site, as their author page shows them.
 *
 * @package Teme
 * @since   1.36.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

/**
 * One of the people who write for the site, as their author page shows them
 * to readers. Never an email address or an account's role.
 *
 * @since 1.36.0
 */
final readonly class WriterProfile
{
    /**
     * @param  string|null  $id  the account ID, as PersonRef gives it; null for someone credited who has no account
     * @param  string  $name  the name the site shows for them
     * @param  string|null  $url  the whole address of their author page; null when they have none
     * @param  string|null  $bio  what they wrote about themselves
     * @param  string|null  $picture  the whole address of their picture; null for none
     * @param  string|null  $role  what they do, in their own words, such as "Political editor"
     * @param  string|null  $coverage  what they write about, in their own words
     * @param  list<array{label: string, url: string}>  $links  the links they chose to show, at most six
     * @param  int  $published  how many published items credit them
     *
     * @since 1.36.0
     */
    public function __construct(
        public ?string $id,
        public string $name,
        public ?string $url,
        public ?string $bio,
        public ?string $picture,
        public ?string $role,
        public ?string $coverage,
        public array $links,
        public int $published,
    ) {}
}
