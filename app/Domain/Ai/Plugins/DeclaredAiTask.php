<?php

/**
 * One AI task a plugin declares in its manifest's `contributes.aiTasks`:
 * its id, the label and description people read, what a model needs to do
 * it, what it sends (its own brief, a draft, or published text), the
 * most tokens an answer may hold, and the most web searches one request may
 * run when it needs web-search.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Plugins;

use App\Domain\Ai\AiCapability;

final readonly class DeclaredAiTask
{
    /**
     * @param  list<AiCapability>  $needs
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public array $needs,
        public string $sends,
        public int $maxOutputTokens,
        public int $maxSearches = 0,
    ) {}

    /**
     * Returns whether the task searches the web: whether it needs web-search.
     */
    public function searches(): bool
    {
        return in_array(AiCapability::WebSearch, $this->needs, true);
    }

    /**
     * Returns whether the task is a run with tools: whether it needs tools.
     * Such a task is run only through SiteAiRuns, never asked.
     *
     * @since 1.24.0
     */
    public function runs(): bool
    {
        return in_array(AiCapability::Tools, $this->needs, true);
    }

    /**
     * Returns what the task needs, as the consent record keeps it: each
     * capability's value, in the order declared.
     *
     * @return list<string>
     */
    public function needValues(): array
    {
        return array_map(fn (AiCapability $need): string => $need->value, $this->needs);
    }
}
