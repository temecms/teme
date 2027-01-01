<?php

/**
 * One region of the active theme, as its manifest declares it.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Cards;

/**
 * One region of the active theme, as its manifest declares it.
 *
 * @since 1.42.0
 */
final readonly class ThemeRegion
{
    /**
     * @param  CardRegion  $region  its slug, its theme and its size, as a card in it is told
     * @param  string  $label  the name Structure › Regions shows
     * @param  string|null  $group  the group it is listed under there, or null
     * @param  int|null  $minWidth  the narrowest screen it is drawn on, in pixels; null for every screen
     * @param  list<string>  $cards  the plugin's own cards it takes, by the ids the manifest gives them
     *
     * @since 1.42.0
     */
    public function __construct(
        public CardRegion $region,
        public string $label,
        public ?string $group,
        public ?int $minWidth,
        public array $cards,
    ) {}
}
