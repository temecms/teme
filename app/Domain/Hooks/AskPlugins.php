<?php

/**
 * Asks plugins about something as it happens, within a time budget: a
 * listener that fails, answers the wrong type or takes too long is recorded
 * and passed over, so a plugin can slow or break nothing it was asked about
 * (issue 1362).
 *
 * @package Teme
 * @since   2.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Hooks;

use Teme\Contracts\Hooks\Gate;
use Teme\Contracts\Hooks\Transform;

final readonly class AskPlugins
{
    /** The time one plugin has to answer, in milliseconds. */
    public const int CALL_BUDGET_MS = 150;

    /** The time every plugin asked one question has together, in milliseconds. */
    public const int ALL_BUDGET_MS = 400;

    public function __construct(private HookDispatcher $dispatcher) {}

    /**
     * Whether a plugin listens, so that what only a listener needs is built only then.
     *
     * @param  class-string  $hook
     */
    public function wants(string $hook): bool
    {
        return $this->dispatcher->wants($hook);
    }

    /**
     * The first plugin's reason for refusing, or null when none refuses.
     */
    public function refusal(Gate $question): ?string
    {
        return $this->dispatcher->gate($question, $this->budget())?->reason;
    }

    /**
     * The value as the last good listener left it.
     */
    public function changed(Transform $question): mixed
    {
        return $this->dispatcher->transform($question, $this->budget());
    }

    private function budget(): TimeBudget
    {
        return new TimeBudget(
            self::CALL_BUDGET_MS,
            self::ALL_BUDGET_MS,
            static fn (): int => (int) hrtime(true),
            fn (string $owner, int $milliseconds, int $budget): ListenerFailed => new ListenerFailed(
                "{$owner} took {$milliseconds} ms to answer, over its {$budget} ms budget, so its answer was passed over.",
            ),
        );
    }
}
