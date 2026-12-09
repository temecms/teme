<?php

/**
 * Says where a card may go, as the card itself decides: a plugin's card
 * names the places its manifest declares (regions, articles), so
 * DocumentValidator asks the card rather than the card type. A CardType
 * implements it beside CardType, in place of RegionCard.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards;

interface PlacedCard
{
    /**
     * Whether this card, with these attributes, may sit in a document: in a
     * theme's region when $inRegion, otherwise in a post or page.
     *
     * @param  array<string, mixed>  $attrs
     */
    public function allowedIn(array $attrs, bool $inRegion): bool;
}
