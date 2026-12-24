<?php

/**
 * One of the people who write for the site, as their author page shows them.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

/**
 * One of the people who write for the site, as their author page shows them
 * (issue 1404), from `<x-teme::writers>`. Never an email address or an
 * account's role.
 */
final readonly class Writer
{
    /**
     * @param  Person  $person  their name, author page, bio and picture, as a byline has them
     * @param  int  $published  how many published items credit them, in the page's language
     * @param  string|null  $role  what they do, as they wrote it, such as "Political editor"; null for none
     * @param  string|null  $coverage  what they write about, as they wrote it; null for none
     * @param  list<ProfileLink>  $links  the links they chose to show, at most six
     */
    public function __construct(
        public Person $person,
        public int $published,
        public ?string $role = null,
        public ?string $coverage = null,
        public array $links = [],
    ) {}
}
