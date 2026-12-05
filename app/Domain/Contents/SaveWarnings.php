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
     * @since next
     */
    public function hold(?string $sentence): void
    {
        $this->held = $sentence;
    }

    /**
     * Keeps the held sentence for the save that goes ahead, ahead of the
     * plugins' warnings.
     *
     * @since next
     */
    public function keepHeld(): void
    {
        if ($this->held !== null) {
            $this->add($this->held);
            $this->held = null;
        }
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

        return $warnings;
    }
}
