<?php

declare(strict_types=1);

namespace Tests\Fixtures\Ai;

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiUsage;

/**
 * What a fake model does in a run with tools, round by round: each round
 * calls tools, or answers with text, or fails. Played by FakeAiProvider
 * through the run's session, as the library's loop would.
 */
final readonly class RunScript
{
    /**
     * @param  list<array{calls?: list<array{0: string, 1: array<string, mixed>}>, text?: string, fail?: AiFailure, usage?: AiUsage}>  $rounds
     */
    public function __construct(public array $rounds) {}
}
