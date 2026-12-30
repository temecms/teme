<?php

/**
 * What the running Operations announce to plugins (I-3353): a list for each
 * Operation executing, nested as Operations nest, which BaseOperation opens
 * before perform(), closes after it, and delivers after the outermost
 * commit, never after a rollback (rule 6). Only what a plugin listens for
 * is kept. Scoped to a request or a job.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Hooks;

use Closure;
use LogicException;
use Teme\Contracts\Hooks\Notification;

final class PendingNotifications
{
    /** @var array<int, list<array{0: class-string<Notification>, 1: Closure(): Notification, 2: string|null}>> */
    private array $open = [];

    public function __construct(private readonly HookDispatcher $dispatcher) {}

    /**
     * Opens a list for an Operation about to perform.
     */
    public function open(): void
    {
        $this->open[] = [];
    }

    /**
     * Adds a notification to the innermost Operation's list, to be built
     * after commit, when a plugin listens for it; with $only, for that owner
     * alone, when it listens.
     *
     * @param  class-string<Notification>  $hook
     * @param  Closure(): Notification  $build
     *
     * @throws LogicException outside an Operation: only an Operation announces a change (rule 1)
     */
    public function add(string $hook, Closure $build, ?string $only = null): void
    {
        $innermost = array_key_last($this->open);

        if ($innermost === null) {
            throw new LogicException('Only an Operation announces a change (rule 1): announce it from inside perform().');
        }

        if ($this->dispatcher->wants($hook, $only)) {
            $this->open[$innermost][] = [$hook, $build, $only];
        }
    }

    /**
     * Whether an Operation runs now, so a change can be announced.
     */
    public function announcing(): bool
    {
        return $this->open !== [];
    }

    /**
     * Closes the innermost Operation's list, and returns what it announced, in order.
     *
     * @return list<array{0: class-string<Notification>, 1: Closure(): Notification, 2: string|null}>
     */
    public function close(): array
    {
        return array_pop($this->open) ?? [];
    }
}
