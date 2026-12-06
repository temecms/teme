<?php

/**
 * The vectors, one for each text in the order sent; the provider, model and
 * dimensions; the tokens; the cost when known; and the request's record.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * The vectors, one for each text in the order sent; the provider, model and
 * dimensions that made them; the tokens; the cost when known; and the ID of
 * the request's record in AI activity.
 *
 * @since 1.19.0
 */
final readonly class AiEmbeddings
{
    /**
     * @param  list<list<float>>  $vectors  one for each text sent, in the same order
     * @param  int|null  $costMicrounits  in whole micro-dollars; null when the model has no price
     *
     * @since 1.19.0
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
