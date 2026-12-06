<?php

/**
 * What one embeddings request to a service gave back: a vector for each text,
 * in the order sent, the tokens it counted and the time it took (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai;

final readonly class AiVectors
{
    /**
     * @param  list<list<float>>  $vectors  one for each text sent, in the same order
     */
    public function __construct(
        public array $vectors,
        public int $inputTokens,
        public int $latencyMs,
    ) {}
}
