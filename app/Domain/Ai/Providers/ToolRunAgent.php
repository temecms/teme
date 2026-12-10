<?php

/**
 * A run with tools as laravel/ai asks it: the system message as its
 * instructions, the plugin's earlier turns, core's tools as the library's
 * and a limit on its rounds. Before each round the run's session is asked
 * whether another may start, which is where the budget and the deadline stop
 * it. It keeps no conversation and approves nothing: what a tool proposes is
 * core's own record (RunSession).
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\RunSession;
use App\Domain\Ai\AiUsage;
use Closure;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;

#[CacheInstructions]
final class ToolRunAgent implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $earlier
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        private readonly string $system,
        private readonly array $earlier,
        private readonly int $limit,
        private readonly array $options,
        private readonly RunSession $session,
    ) {}

    public function instructions(): string
    {
        return $this->system;
    }

    public function messages(): iterable
    {
        return $this->earlier;
    }

    public function maxTokens(): int
    {
        return $this->limit;
    }

    /**
     * The most steps the library may take: one a round the run allows.
     */
    public function maxSteps(): int
    {
        return $this->session->maxRounds;
    }

    public function providerOptions(Lab|string $provider): array
    {
        return $this->options;
    }

    /**
     * @return list<LibraryTool>
     */
    public function tools(): iterable
    {
        return array_values(array_map(fn (AgentTool $tool): LibraryTool => new LibraryTool($tool, $this->session), $this->session->tools));
    }

    /**
     * Asks the session for each round before it is sent, and gives it the
     * tokens the round used once it is answered.
     *
     * @return list<Closure>
     */
    public function middleware(): array
    {
        return [
            function (PendingStep $step, Closure $next): StepResult {
                if (! $this->session->beginRound()) {
                    return StepResult::stop();
                }

                return $next($step)->then(function (StepResponse $response): void {
                    $usage = $response->usage;
                    $this->session->spent(new AiUsage(
                        max(0, $usage->uncachedInputTokens()),
                        $usage->outputTokens,
                        $usage->cacheReadInputTokens ?? 0,
                        $usage->cacheWriteInputTokens ?? 0,
                    ));
                });
            },
        ];
    }
}
