<?php

/**
 * One of a plugin's cards as it was saved: its node's ID, which card it is
 * and the values of its fields.
 *
 * @package Teme
 * @since   1.31.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Cards;

/**
 * One of a plugin's cards as it was saved: its node's ID, which card it is
 * and the values of its fields.
 *
 * @since 1.31.0
 */
final readonly class SavedCard
{
    /**
     * @param  string  $id  the card's node ID, the same as render() is given in every revision
     * @param  string  $card  the card's ID, as the plugin's manifest declares it
     * @param  array<string, mixed>  $values  by field key, as stored; a field never filled in is missing
     *
     * @since 1.31.0
     */
    public function __construct(
        public string $id,
        public string $card,
        public array $values,
    ) {}
}
