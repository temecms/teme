<?php

/**
 * One run's state while it goes on: the person and plugin it is for, the
 * tools it may call, the rounds so far and the standing check before each,
 * the calls made (figures only) and the limits that hold for the one run.
 * Whatever drives the model, a library's loop or a test's script, asks for a
 * round with beginRound() and runs each tool call through call(), so a call
 * is always the acting person's, recorded and bounded the same way.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

use App\Domain\Ai\AiUsage;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

final class RunSession
{
    /** The most calls one run records; a call past it is refused and not recorded. */
    public const int MOST_CALLS = 100;

    /** The most characters of a tool's answer the model is given. */
    public const int MOST_ANSWER = 60_000;

    public int $rounds = 0;

    /** Rounds that ended with an answer from the model. */
    private int $finished = 0;

    /** How the run ended when it did not simply finish: limit, time or budget. */
    public ?string $stop = null;

    private AiUsage $usage;

    /** @var list<ToolCallRecord> */
    private array $calls = [];

    /** @var array<string, int> */
    private array $counted = [];

    /** @var list<PendingProposal> */
    private array $proposals = [];

    /**
     * @param  array<string, AgentTool>  $tools  by id; only the tools switched on
     * @param  Closure(int): ?string  $standing  given the rounds run so far, why another may not start (budget), or null
     */
    public function __construct(
        public readonly string $runId,
        public readonly string $actingPersonId,
        public readonly string $plugin,
        public readonly array $tools,
        public readonly int $maxRounds,
        private readonly Closure $standing,
        public readonly CarbonImmutable $deadline,
        public readonly ?string $itemId = null,
    ) {
        $this->usage = new AiUsage;
    }

    /**
     * Starts the next round, or says no and records why the run stops: the
     * round limit is `limit`, the deadline is `time`, the site's or the plugin's
     * budget or hourly limit is `budget`. The first round was checked when
     * the run was accepted.
     */
    public function beginRound(): bool
    {
        if ($this->rounds >= $this->maxRounds) {
            $this->stop ??= 'limit';

            return false;
        }

        if (CarbonImmutable::now()->greaterThanOrEqualTo($this->deadline)) {
            $this->stop ??= 'time';

            return false;
        }

        if ($this->rounds > 0 && ($this->standing)($this->rounds) !== null) {
            $this->stop ??= 'budget';

            return false;
        }

        $this->rounds++;

        return true;
    }

    /**
     * Whether the run may start over on another model: true, and the round
     * its failed first attempt began is given back, only while no round has
     * finished, so nothing the run did is thrown away.
     */
    public function mayRestart(): bool
    {
        if ($this->finished > 0) {
            return false;
        }

        $this->rounds = 0;

        return true;
    }

    /**
     * Adds a round's tokens to the run's.
     */
    public function spent(AiUsage $round): void
    {
        $this->finished++;
        $this->usage = new AiUsage(
            $this->usage->input + $round->input,
            $this->usage->output + $round->output,
            $this->usage->cacheRead + $round->cacheRead,
            $this->usage->cacheWrite + $round->cacheWrite,
            $this->usage->searches + $round->searches,
        );
    }

    /**
     * The tokens the rounds so far used.
     */
    public function usage(): AiUsage
    {
        return $this->usage;
    }

    /**
     * Runs one call as the acting person and records it; a tool that fails
     * is refused as invalid, and nothing it said reaches the model.
     *
     * @param  array<string, mixed>  $input
     */
    public function call(string $toolId, array $input): string
    {
        $tool = $this->tools[$toolId] ?? null;

        if ($tool === null) {
            return __('That tool is not available here.');
        }

        if (count($this->calls) >= self::MOST_CALLS) {
            return __('This run has made as many tool calls as it may.');
        }

        try {
            $outcome = $tool->run(new ToolCallContext($this->actingPersonId, $this->plugin, $this->runId, $this->rounds, $this), $input);
        } catch (Throwable $failure) {
            report($failure);
            $outcome = ToolOutcome::refused('invalid', __('That call could not be made.'));
        }

        $this->calls[] = new ToolCallRecord(count($this->calls) + 1, max(1, $this->rounds), $toolId, $outcome->outcome, $outcome->itemId, $outcome->refusal, $outcome->count, $outcome->proposalId);

        return mb_substr($outcome->text, 0, self::MOST_ANSWER);
    }

    /**
     * Counts one use of a limited thing in this run, such as a proposal of a
     * kind, and returns how many there now are.
     */
    public function count(string $what): int
    {
        return $this->counted[$what] = ($this->counted[$what] ?? 0) + 1;
    }

    /**
     * How many uses of a limited thing this run has made.
     */
    public function counted(string $what): int
    {
        return $this->counted[$what] ?? 0;
    }

    /**
     * The calls made, in order.
     *
     * @return list<ToolCallRecord>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * Holds a proposal until the run ends and is recorded.
     */
    public function hold(PendingProposal $proposal): void
    {
        $this->proposals[] = $proposal;
    }

    /**
     * The proposals made, in order.
     *
     * @return list<PendingProposal>
     */
    public function proposals(): array
    {
        return $this->proposals;
    }
}
