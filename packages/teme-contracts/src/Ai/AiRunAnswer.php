<?php

/**
 * What a run came to: the model's final text, why it stopped, how many rounds
 * it took, the proposals it left for the person, and its cost.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * What a run came to: the id of its record in AI activity, the model's final
 * text (empty when it stopped before one), why it stopped (finished, limit, time or
 * budget), the rounds taken, the ids of the proposals it left waiting for the
 * person, and its cost when known.
 *
 * @since 1.24.0
 */
final readonly class AiRunAnswer
{
    /**
     * @param  string  $stop  finished, limit (the round limit was reached), time (the run ran out of time) or budget (the site's or the plugin's budget or hourly limit was reached)
     * @param  list<string>  $proposals  proposal ids, in the order they were made
     * @param  int|null  $costMicrounits  millionths of a dollar; null when the model has no price
     *
     * @since 1.24.0
     */
    public function __construct(
        public string $runId,
        public string $text,
        public string $stop,
        public int $rounds,
        public array $proposals,
        public ?int $costMicrounits,
    ) {}
}
