<?php

/**
 * The hits of one call, closest first, and the space they were read from.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

/**
 * The hits of one call, closest first, and the space they were read from.
 *
 * @since 1.19.0
 */
final readonly class NearHits
{
    /**
     * @param  list<NearHit>  $hits  closest first
     * @param  string  $space  provider, model, dimensions and recipe, such as openai:text-embedding-3-small:1536:r1; empty when there is no space to read
     *
     * @since 1.19.0
     */
    public function __construct(
        public array $hits,
        public string $space,
    ) {}
}
