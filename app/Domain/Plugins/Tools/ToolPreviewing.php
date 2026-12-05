<?php

/**
 * While a plugin's tool previews what it would change, every door that
 * writes refuses (issue 785): a preview changes nothing. Bound scoped: one
 * request or job.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Closure;
use Teme\Contracts\Content\WriteRefused;

/**
 * Open while a tool's preview() runs, or the run of a tool that only reads.
 * Each door's write asks it first, and it notes that the plugin tried, so
 * the caller can record a fault even when the plugin caught the refusal.
 */
final class ToolPreviewing
{
    private int $open = 0;

    private bool $tried = false;

    private bool $triedLast = false;

    private string $sentence = '';

    /**
     * Runs the preview, or a read tool's run, with every write door shut,
     * and opens them after, however it ends. Returns what it returned, and
     * whether the plugin tried to write meanwhile. A write is refused with
     * $sentence, or the preview's own sentence when none is given.
     *
     * @template T
     *
     * @param  Closure(): T  $preview
     *
     * @return array{0: T, 1: bool}
     */
    public function during(Closure $preview, ?string $sentence = null): array
    {
        $this->open++;
        $before = $this->tried;
        $saying = $this->sentence;
        $this->tried = false;
        $this->sentence = $sentence ?? __('A preview changes nothing.');

        try {
            $result = $preview();

            return [$result, $this->tried];
        } finally {
            $this->triedLast = $this->tried;
            $this->tried = $before || $this->tried;
            $this->sentence = $saying;
            $this->open--;
        }
    }

    /**
     * Whether the plugin tried to write during the last during() that ended,
     * however it ended.
     */
    public function triedLast(): bool
    {
        return $this->triedLast;
    }

    /**
     * The sentence a write is refused with now.
     */
    public function sentence(): string
    {
        return $this->sentence;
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

            throw new WriteRefused($previewing->sentence());
        }
    }
}
