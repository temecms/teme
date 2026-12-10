<?php

/**
 * One tool call as the run's record keeps it: which tool, in which round,
 * for which item, how it ended and how many rows it found. Never the call's
 * arguments or what the tool returned.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

final readonly class ToolCallRecord
{
    public function __construct(
        public int $position,
        public int $round,
        public string $tool,
        public string $outcome,
        public ?string $itemId = null,
        public ?string $refusal = null,
        public ?int $count = null,
        public ?string $proposalId = null,
    ) {}
}
