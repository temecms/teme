<?php

/**
 * The answer: text, or data when a schema was sent; the model; the tokens; the
 * cost when known; and the ID of the request's record.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * The answer: text, or data when a schema was sent; the model; the tokens;
 * the cost when known; and the ID of the request's record. For a task that
 * needs web-search, also how many searches ran and the pages it drew on
 * (since 1.11.0).
 *
 * @since 1.0.0
 */
final readonly class AiAnswer
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  int|null  $costMicrodollars  null when the model has no price
     * @param  int  $searches  how many web searches the AI service ran for it, counted in the cost (since 1.11.0)
     * @param  list<AiSource>  $sources  the web pages the answer drew on, as the service cited them (since 1.11.0)
     *
     * @since 1.0.0
     */
    public function __construct(
        public string $model,
        public ?string $text,
        public ?array $data,
        public int $inputTokens,
        public int $outputTokens,
        public ?int $costMicrodollars,
        public string $requestId,
        /** @since 1.11.0 */
        public int $searches = 0,
        /**
         * @var list<AiSource>
         *
         * @since 1.11.0
         */
        public array $sources = [],
    ) {}
}
