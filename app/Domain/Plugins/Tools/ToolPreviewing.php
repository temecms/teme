<?php

/**
 * While a plugin's tool previews what it would change, every door that
 * writes refuses (issue 785): a preview changes nothing. Bound scoped: one
 * request or job.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Closure;
use Teme\Contracts\Content\WriteRefused;

/**
 * Open while a tool's preview() runs. Each door's write asks it first, and
 * it notes that the plugin tried, so the preview's caller can record a
 * fault even when the plugin caught the refusal.
 */
final class ToolPreviewing
{
    private int $open = 0;

    private bool $tried = false;

    /**
     * Runs the preview with every write door shut, and opens them after,
     * however the preview ends. Returns what it returned, and whether the
     * plugin tried to write meanwhile.
     *
     * @template T
     *
     * @param  Closure(): T  $preview
     *
     * @return array{0: T, 1: bool}
     */
    public function during(Closure $preview): array
    {
        $this->open++;
        $before = $this->tried;
        $this->tried = false;

        try {
            $result = $preview();

            return [$result, $this->tried];
        } finally {
            $this->tried = $before || $this->tried;
            $this->open--;
        }
    }

    /**
     * Whether a tool's preview runs now.
     */
    public function isOpen(): bool
    {
        return $this->open > 0;
    }

    /**
     * Whether the plugin tried to write during the preview that runs now.
     */
    public function tried(): bool
    {
        return $this->tried;
    }

    /**
     * Notes that the plugin tried to write, while a preview runs.
     */
    public function attempt(): void
    {
        if ($this->isOpen()) {
            $this->tried = true;
        }
    }

    /**
     * A write door's step: refuses, and notes the attempt, while a preview runs.
     *
     * @throws WriteRefused
     */
    public static function refuseWrites(): void
    {
        $previewing = app(self::class);

        if ($previewing->isOpen()) {
            $previewing->attempt();

            throw new WriteRefused(__('A preview changes nothing.'));
        }
    }
}
