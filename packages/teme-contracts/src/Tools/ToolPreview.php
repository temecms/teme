<?php

/**
 * What a tool would change, as its preview says it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

use InvalidArgumentException;

/**
 * What a tool would change, as its preview says it: one sentence, and each
 * change, at most 100.
 *
 * @since next
 */
final readonly class ToolPreview
{
    /** The most changes a preview may list. @since next */
    public const int MOST_CHANGES = 100;

    /**
     * @param  string  $summary  one sentence
     * @param  list<ToolChange>  $changes
     *
     * @throws InvalidArgumentException for an empty summary, more than 100 changes, or one that isn't a ToolChange
     *
     * @since next
     */
    public function __construct(
        public string $summary,
        public array $changes = [],
    ) {
        if (trim($summary) === '') {
            throw new InvalidArgumentException('A preview needs a summary.');
        }

        if (count($changes) > self::MOST_CHANGES) {
            throw new InvalidArgumentException('A preview lists at most 100 changes.');
        }

        foreach ($changes as $change) {
            if (! self::isChange($change)) {
                throw new InvalidArgumentException('A preview’s changes are ToolChange values.');
            }
        }
    }

    /**
     * Whether a value a plugin listed is a change: plugins are not checked
     * by static analysis, so their lists are checked when they're built.
     */
    private static function isChange(mixed $value): bool
    {
        return $value instanceof ToolChange;
    }

    /**
     * A preview of a run that would change nothing.
     *
     * @since next
     */
    public static function nothing(string $summary): self
    {
        return new self($summary);
    }
}
