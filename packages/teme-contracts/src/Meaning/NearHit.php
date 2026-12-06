<?php

/**
 * One published item and how close it is in meaning.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

/**
 * One published item and how close it is in meaning.
 *
 * @since 1.19.0
 */
final readonly class NearHit
{
    /**
     * @param  float  $similarity  cosine similarity, -1 to 1, higher is closer
     * @param  bool  $stale  whether its vector was made from an older revision than the one published now
     *
     * @since 1.19.0
     */
    public function __construct(
        public string $contentId,
        public float $similarity,
        public bool $stale = false,
    ) {}
}
