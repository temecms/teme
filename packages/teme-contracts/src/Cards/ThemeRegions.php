<?php

/**
 * Lists the active theme's regions, for a plugin granted pages.insert.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Cards;

/**
 * Lists the active theme's regions, for a plugin granted pages.insert, so it
 * can say where its cards may go. A person places them, on Structure ›
 * Regions.
 *
 * @since 1.42.0
 */
interface ThemeRegions
{
    /**
     * Every region the active theme declares, in its manifest's order, empty
     * ones too.
     *
     * @return list<ThemeRegion>
     *
     * @since 1.42.0
     */
    public function all(): array;

    /**
     * The address of Structure › Regions in the admin.
     *
     * @since 1.42.0
     */
    public function screen(): string;
}
