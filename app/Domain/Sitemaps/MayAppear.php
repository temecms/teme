<?php

/**
 * A sitemap provider whose children can appear later: it names those it
 * would list once the site has something for them, so the index is tagged
 * for them and a change that adds one refreshes the stored index.
 *
 * @package Teme
 * @since   1.24.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Sitemaps;

/**
 * Names the children a provider has no entries for now but may list later.
 */
interface MayAppear
{
    /**
     * The children this provider lists now or may list once the site has
     * entries for them, in the index's order.
     *
     * @return list<string>
     */
    public function mayAppear(): array;
}
