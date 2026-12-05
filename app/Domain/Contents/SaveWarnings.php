<?php

/**
 * The warnings plugins gave for the saves of one request, held until the
 * controller that made them shows each sentence beside the save.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

use App\Domain\Hooks\TimeBudget;
use Closure;

/**
 * The warnings plugins gave for the saves of one request. Scoped to the
 * request, so a warning never outlives the save that gave it.
 *
 * @since 1.11.0
 */
final class SaveWarnings
{
    /** Most warnings one save keeps; the rest are passed over. */
    public const int MOST_PER_SAVE = 3;

    /** Characters one warning keeps; a longer sentence is cut to this. */
    public const int MOST_CHARACTERS = 300;

    /** @var list<string> */
    private array $warnings = [];

    /** What plugins changed in the save being checked, kept only once the save goes ahead. */
    private ?string $held = null;

    /** Whether a save kept a sentence saying what plugins changed in it, since the last take(). */
    private bool $changed = false;

    /** The time the plugins may take on the save being checked, across its change and its check. */
    private ?TimeBudget $budget = null;

    /**
     * Keeps one warning sentence for the save being made, cut to 300
     * characters, and passes it over once the save already has three.
     *
     * @since 1.11.0
     */
    public function add(string $reason): void
    {
        if (count($this->warnings) >= self::MOST_PER_SAVE) {
            return;
        }

        $this->warnings[] = mb_substr($reason, 0, self::MOST_CHARACTERS);
    }

    /**
     * Holds the sentence saying what plugins changed in the save about to be
     * checked, or forgets the one held when $sentence is null. It is shown
     * only once keepHeld() says the save goes ahead.
     *
     * @since 1.16.0
     */
    public function hold(?string $sentence): void
    {
        $this->held = $sentence;
    }

    /**
     * Keeps the held sentence for a save once it is written, ahead of the
     * plugins' warnings, marks that a plugin changed what was saved, and
     * ends the save's time budget.
     *
     * @since 1.16.0
     */
    public function keepHeld(): void
    {
        $this->budget = null;

        if ($this->held === null) {
            return;
        }

        array_unshift($this->warnings, mb_substr($this->held, 0, self::MOST_CHARACTERS));
        $this->warnings = array_slice($this->warnings, 0, self::MOST_PER_SAVE);
        $this->held = null;
        $this->changed = true;
    }

    /**
     * Returns whether a save since the last take() kept what plugins changed
     * in it, so the editor takes the values stored.
     *
     * @since 1.16.0
     */
    public function changed(): bool
    {
        return $this->changed;
    }

    /**
     * Starts the time budget of a save about to be changed and checked,
     * made by $make, in place of any earlier one.
     *
     * @param  Closure(): TimeBudget  $make
     *
     * @since 1.16.0
     */
    public function startBudget(Closure $make): TimeBudget
    {
        return $this->budget = $make();
    }

    /**
     * Returns the time budget the save's change started, or one made by
     * $make when nothing started one, and ends it: one save's plugins share
     * one budget across its change and its check.
     *
     * @param  Closure(): TimeBudget  $make
     *
     * @since 1.16.0
     */
    public function takeBudget(Closure $make): TimeBudget
    {
        $budget = $this->budget ?? $make();
        $this->budget = null;

        return $budget;
    }

    /**
     * Forgets everything held for a refused save, its warnings and what
     * plugins changed in it, so none of it reaches a later notice.
     *
     * @since 1.16.0
     */
    public function refused(): void
    {
        $this->warnings = [];
        $this->held = null;
        $this->budget = null;
    }

    /**
     * Returns the warnings held, in the order given, and empties the list.
     *
     * @return list<string>
     *
     * @since 1.11.0
     */
    public function take(): array
    {
        $warnings = $this->warnings;
        $this->warnings = [];
        $this->changed = false;

        return $warnings;
    }
}
