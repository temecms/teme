<?php

/**
 * Whether the site can find items by meaning now, why not, and how far its
 * items have been learned.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

/**
 * Whether the site can find items by meaning now, why not, and how far its
 * items have been learned.
 *
 * @since 1.19.0
 */
final readonly class MeaningStatus
{
    /**
     * @param  string  $reason  one of: no-extension, off, no-model, building, budget, ok
     * @param  string|null  $space  the space reads use, such as openai:text-embedding-3-small:1536:r1; null when there is none
     * @param  int  $itemsWithVectors  published items with a vector in that space
     * @param  int  $itemsWanted  published items of searchable types
     *
     * @since 1.19.0
     */
    public function __construct(
        public bool $available,
        public string $reason,
        public ?string $space,
        public int $itemsWithVectors,
        public int $itemsWanted,
    ) {}
}
