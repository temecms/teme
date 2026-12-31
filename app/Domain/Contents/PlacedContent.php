<?php

/**
 * What PlaceContent did (issue 57): the item's title and address before and
 * after, which way it went among the same items, and where it was, so an Undo
 * can put it back.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

final readonly class PlacedContent
{
    /**
     * @param  string|null  $addressBefore  as the site shows it, or null for an item readers can't open
     * @param  int  $step  below 0 when it went up among the same items, above 0 when down, 0 when it stayed or its parent changed
     * @param  string|null  $wasUnder  the parent it had, or null for the top level
     * @param  string  $wasAfter  PlaceContentInput::FIRST, or the ID of the item it stood right after
     */
    public function __construct(
        public string $title,
        public ?string $addressBefore,
        public ?string $addressAfter,
        public bool $parentChanged,
        public int $step,
        public ?string $wasUnder,
        public string $wasAfter,
    ) {}
}
