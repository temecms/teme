<?php

/**
 * A list phase whose list may hold objects of a kind the person left behind
 * on Choose (issue 656): such an object is passed over before anything is
 * written, so it has no map row, no message and no count on the report.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases;

interface PassesOverLeftKinds
{
    /**
     * Whether the object belongs to a kind the run's choices leave behind.
     * Writes nothing.
     *
     * @param  array<string, mixed>  $item
     */
    public function leftBehind(array $item, ImportContext $context): bool;
}
