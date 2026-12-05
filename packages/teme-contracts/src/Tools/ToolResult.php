<?php

/**
 * What a tool's run did, and what it gives back.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

/**
 * What a tool's run did, in one sentence, and its output, which Teme checks
 * against the tool's output schema before the run's writes are kept.
 *
 * @since next
 */
final readonly class ToolResult
{
    /**
     * @param  string  $summary  one sentence
     * @param  array<string, mixed>  $output  what the output schema describes
     *
     * @since next
     */
    public function __construct(
        public string $summary,
        public array $output = [],
    ) {}
}
