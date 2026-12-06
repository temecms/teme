<?php

/**
 * Where an embedding space stands: being built beside the active one, the
 * one reads use, or kept for a while after a newer one took over.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

enum SpaceState: string
{
    case Building = 'building';
    case Active = 'active';
    case Retired = 'retired';
}
