<?php

/**
 * One earlier turn of a plugin's own conversation, sent with a run so the
 * model sees what was said before: who said it and the text.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

use InvalidArgumentException;

/**
 * One earlier turn of the plugin's own conversation: the person's or the
 * assistant's, as text only. Teme keeps no conversation; the plugin keeps
 * its own and sends the turns a run should see.
 *
 * @since 1.24.0
 */
final readonly class AiTurn
{
    /**
     * The longest a turn's text may be, in characters.
     *
     * @since 1.24.0
     */
    public const int MOST_TEXT = 20_000;

    /**
     * @param  string  $role  person or assistant
     * @param  string  $text  1 to 20,000 characters
     *
     * @throws InvalidArgumentException for a role or text outside these bounds
     *
     * @since 1.24.0
     */
    public function __construct(public string $role, public string $text)
    {
        if (! in_array($role, ['person', 'assistant'], true)) {
            throw new InvalidArgumentException('An AI turn is the person’s or the assistant’s.');
        }

        if (trim($text) === '' || mb_strlen($text) > self::MOST_TEXT) {
            throw new InvalidArgumentException('An AI turn’s text must be 1 to 20,000 characters.');
        }
    }
}
