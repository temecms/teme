<?php

/**
 * An optional ability of a plugin that gives page insertions: it puts them
 * in named groups, so one script or stylesheet can serve a whole group.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Insertions;

/**
 * Implemented beside PageInsertionContributor by a plugin that puts its
 * insertions in groups. A script or stylesheet the manifest declares for
 * `group:<name>` is linked once on a page that draws any insertion of that
 * group, and a theme switches it off with `code:group:<name>`.
 *
 * @since 1.22.0
 */
interface GroupsInsertions
{
    /**
     * The group of each insertion, by the insertion's id (its key after
     * the plugin's code and a dot). A group is 2 to 41 lower-case letters,
     * digits and hyphens, starting with a letter; an insertion not listed
     * is in no group, and one named wrongly is left out.
     *
     * @return array<string, string>
     *
     * @since 1.22.0
     */
    public function insertionGroups(): array;
}
