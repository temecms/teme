<?php

/**
 * What one embeddings request gave back: a vector for each text, in the
 * order sent, the model that made them, the tokens and the cost when known.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

final readonly class EmbeddedTexts
{
    /**
     * @param  list<list<float>>  $vectors  one for each text sent, in the same order
     * @param  int|null  $costMicrounits  whole micro-dollars; null when the model has no price
     * @param  string  $activityId  the request's line in AI activity
     */
    public function __construct(
        public array $vectors,
        public string $provider,
        public string $model,
        public int $dimensions,
        public int $inputTokens,
        public ?int $costMicrounits,
        public string $activityId,
    ) {}
}
