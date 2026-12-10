<?php

/**
 * One run with tools: the plugin's instructions and the person's question,
 * the plugin's own earlier turns, and how far the run may go.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

use InvalidArgumentException;

/**
 * One run with tools: the plugin's instructions, the person's question (fenced
 * by core), the plugin's own earlier turns, how many rounds it may take at
 * most, and the item the person is on, if any.
 *
 * @since 1.24.0
 */
final readonly class AiRun
{
    /**
     * The most earlier turns a run may carry.
     *
     * @since 1.24.0
     */
    public const int MOST_TURNS = 40;

    /**
     * The most rounds a run may ask for; the site's own setting caps it too.
     *
     * @since 1.24.0
     */
    public const int MOST_ROUNDS = 20;

    /**
     * @param  string  $task  a task id the plugin declares, one that needs tools
     * @param  string  $instructions  the system message, at most 100,000 characters
     * @param  string  $question  what the person asked, at most 20,000 characters
     * @param  list<AiTurn>  $earlier  the plugin's own earlier turns, oldest first, at most 40
     * @param  int|null  $maxRounds  1 to 20, and never more than the site allows; null for what the site allows
     * @param  int  $maxOutputTokens  1 to the task's declared maximum, for each round's answer
     * @param  string|null  $itemId  the item the person is on, recorded with the run
     *
     * @throws InvalidArgumentException for a value outside these bounds
     *
     * @since 1.24.0
     */
    public function __construct(
        public string $task,
        public string $instructions,
        public string $question,
        public array $earlier = [],
        public ?int $maxRounds = null,
        public int $maxOutputTokens = 4096,
        public ?string $itemId = null,
    ) {
        if (trim($task) === '') {
            throw new InvalidArgumentException('An AI run names one of the plugin’s declared tasks.');
        }

        if (trim($instructions) === '' || mb_strlen($instructions) > AiAsk::MOST_INSTRUCTIONS) {
            throw new InvalidArgumentException('An AI run’s instructions must be 1 to 100,000 characters.');
        }

        if (trim($question) === '' || mb_strlen($question) > AiTurn::MOST_TEXT) {
            throw new InvalidArgumentException('An AI run’s question must be 1 to 20,000 characters.');
        }

        // @phpstan-ignore function.alreadyNarrowedType, instanceof.alwaysTrue (the type says list of turns; a plugin's code may not)
        if (count($earlier) > self::MOST_TURNS || ! array_is_list($earlier) || array_any($earlier, fn (mixed $turn): bool => ! $turn instanceof AiTurn)) {
            throw new InvalidArgumentException('An AI run’s earlier turns are a list of at most 40 AiTurn.');
        }

        if ($maxRounds !== null && ($maxRounds < 1 || $maxRounds > self::MOST_ROUNDS)) {
            throw new InvalidArgumentException('An AI run’s rounds must be between 1 and 20.');
        }

        if ($maxOutputTokens < 1 || $maxOutputTokens > 64_000) {
            throw new InvalidArgumentException('An AI run’s output limit must be between 1 and 64,000 tokens.');
        }

        if ($itemId !== null && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $itemId) !== 1) {
            throw new InvalidArgumentException('An AI run’s item is a content ID.');
        }
    }
}
