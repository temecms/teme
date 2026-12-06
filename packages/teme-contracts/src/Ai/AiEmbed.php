<?php

/**
 * One request for vectors: the plugin's declared task, and up to 100 texts.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

use InvalidArgumentException;

/**
 * One request for vectors: the plugin's declared task, and up to 100 texts.
 *
 * @since next
 */
final readonly class AiEmbed
{
    /**
     * The most texts one request may hold.
     *
     * @since next
     */
    public const int MOST_TEXTS = 100;

    /**
     * @param  string  $task  a task id the plugin declares, whose needs include embeddings
     * @param  list<string>  $texts  1 to 100 texts, none empty
     *
     * @throws InvalidArgumentException for a value outside these bounds
     *
     * @since next
     */
    public function __construct(
        public string $task,
        public array $texts,
    ) {
        if (trim($task) === '') {
            throw new InvalidArgumentException('A request for vectors names one of the plugin’s declared tasks.');
        }

        // @phpstan-ignore function.alreadyNarrowedType (the type says list; a plugin's code may not)
        if ($texts === [] || count($texts) > self::MOST_TEXTS || ! array_is_list($texts)) {
            throw new InvalidArgumentException('A request for vectors holds 1 to 100 texts.');
        }

        foreach ($texts as $text) {
            // @phpstan-ignore function.alreadyNarrowedType (the type says string; a plugin's code may not)
            if (! is_string($text) || trim($text) === '') {
                throw new InvalidArgumentException('A request for vectors holds texts, none of them empty.');
            }
        }
    }
}
