<?php

/**
 * What PlaceContent needs: which item, the parent it goes under (null for the
 * top level), where among the items there, and who is asking.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PlaceContentInput implements OperationInput
{
    /** Before every other item there. */
    public const string FIRST = 'first';

    /** After every other item there. */
    public const string LAST = 'last';

    /**
     * @param  string  $after  FIRST, LAST, or the ID of the item it goes right after
     */
    public function __construct(
        public string $contentId,
        public ?string $parentId,
        public string $after,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
