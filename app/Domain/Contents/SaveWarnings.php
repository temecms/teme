<?php

/**
 * The warnings plugins gave for the saves of one request, held until the
 * controller that made them shows each sentence beside the save.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents;

/**
 * The warnings plugins gave for the saves of one request. Scoped to the
 * request, so a warning never outlives the save that gave it.
 *
 * @since next
 */
final class SaveWarnings
{
    /** @var list<string> */
    private array $warnings = [];

    /**
     * Keeps one warning sentence for the save being made.
     *
     * @since next
     */
    public function add(string $reason): void
    {
        $this->warnings[] = $reason;
    }

    /**
     * Returns the warnings held, in the order given, and empties the list.
     *
     * @return list<string>
     *
     * @since next
     */
    public function take(): array
    {
        $warnings = $this->warnings;
        $this->warnings = [];

        return $warnings;
    }
}
