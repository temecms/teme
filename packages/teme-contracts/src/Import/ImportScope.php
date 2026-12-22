<?php

/**
 * What a plugin's importer may ask of the run it is part of: what the
 * WordPress posts and people core imported became in Teme, and whether the run
 * is a catch-up.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Import;

use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\WriteRefused;

/**
 * What a plugin's importer may ask of the run it is part of: what the
 * WordPress posts and people core imported became in Teme, and whether
 * the run is a catch-up. Only core implements it, so it may gain methods.
 *
 * @since 1.0.0
 */
interface ImportScope
{
    /**
     * Returns what an imported WordPress post became in Teme, or null when
     * the import didn't bring it or it is gone.
     *
     * @since 1.0.0
     */
    public function itemFor(int $sourcePostId): ?ItemRef;

    /**
     * Returns the ID of the Teme person a WordPress user became, or null
     * when the import didn't bring them.
     *
     * @since 1.0.0
     */
    public function personFor(int $sourceUserId): ?string;

    /**
     * Returns whether this run catches up on what changed since the last
     * finished import, rather than bringing the whole site.
     *
     * @since 1.0.0
     */
    public function isCatchUp(): bool;

    /**
     * Returns the ID of the person the run runs as: the one a plugin's
     * importer writes as, through its doors that ask for a person.
     *
     * @since 1.20.0
     */
    public function personId(): string;

    /**
     * Returns the ID of the Teme term a WordPress term of that taxonomy
     * became, or null when the import didn't bring it, it is gone, or it
     * isn't a term of that taxonomy.
     *
     * @since 1.20.0
     */
    public function termFor(string $taxonomy, int $sourceTermId): ?string;

    /**
     * Fills in the plugin's own values (its `searchSection` fields) on what
     * an imported WordPress post became, and returns whether any was. A key
     * the item already has a value for is left as it is, so nobody's later
     * work is lost. The values go on the item's draft and on its published
     * version as they stand: no revision is made, a published item gains no
     * unpublished changes, and its hooks aren't told.
     *
     * @param  array<string, mixed>  $own  by the keys the plugin declared
     *
     * @throws WriteRefused when the import didn't bring the post, the plugin keeps no values on its type, or a value doesn't fit its field
     *
     * @since 1.25.0
     */
    public function fillOwn(int $sourcePostId, array $own): bool;
}
