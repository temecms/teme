<?php

/**
 * One request for vectors: the plugin's declared task, and up to 100 texts.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

use InvalidArgumentException;

/**
 * One request for vectors: the plugin's declared task, and up to 100 texts.
 *
 * @since 1.19.0
 */
final readonly class AiEmbed
{
    /**
     * The most texts one request may hold.
     *
     * @since 1.19.0
     */
    public const int MOST_TEXTS = 100;

    /**
     * The texts are things to be found: articles, pages, passages.
     *
     * @since 1.19.0
     */
    public const string DOCUMENT = 'document';

    /**
     * The texts are what someone looks for: a question, a draft to compare.
     * A provider that has a query form uses it; one that hasn't treats it
     * as a document.
     *
     * @since 1.19.0
     */
    public const string QUERY = 'query';

    /**
     * @param  string  $task  a task id the plugin declares, whose needs include embeddings
     * @param  list<string>  $texts  1 to 100 texts, none empty
     * @param  string  $inputType  document or query: what the texts are, for a provider whose model embeds the two differently
     *
     * @throws InvalidArgumentException for a value outside these bounds
     *
     * @since 1.19.0
     */
    public function __construct(
        public string $task,
        public array $texts,
        public string $inputType = self::DOCUMENT,
    ) {
        if (trim($task) === '') {
            throw new InvalidArgumentException('A request for vectors names one of the plugin’s declared tasks.');
        }

        // @phpstan-ignore function.alreadyNarrowedType (the type says list; a plugin's code may not)
        if ($texts === [] || count($texts) > self::MOST_TEXTS || ! array_is_list($texts)) {
            throw new InvalidArgumentException('A request for vectors holds 1 to 100 texts.');
        }

        if ($inputType !== self::DOCUMENT && $inputType !== self::QUERY) {
            throw new InvalidArgumentException('A request for vectors says its texts are documents or a query.');
        }

        foreach ($texts as $text) {
            // @phpstan-ignore function.alreadyNarrowedType (the type says string; a plugin's code may not)
            if (! is_string($text) || trim($text) === '') {
                throw new InvalidArgumentException('A request for vectors holds texts, none of them empty.');
            }
        }
    }
}
