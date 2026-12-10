<?php

/**
 * What a tool knows about the call it is running: the person it runs as, the
 * plugin that asked, the run and the round, and the run's own ledger for the
 * limits that hold for one run. A tool never uses more than this person may.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

final readonly class ToolCallContext
{
    public function __construct(
        public string $actingPersonId,
        public string $plugin,
        public string $runId,
        public int $round,
        public RunSession $session,
    ) {}
}
