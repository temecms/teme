<?php

/**
 * One item found: its content ID, and a snippet of its text.
 *
 * @package Teme
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Search;

/**
 * One item found: its content ID, and a snippet of its text. The snippet is
 * plain text with the places of the matches, and Teme writes the HTML. Until
 * kit 2.0.0 it was HTML, in `$snippetHtml`.
 *
 * @since 0.1.0
 */
final readonly class SearchHit
{
    /**
     * @param  string  $snippet  plain text: a tag in it is shown as text
     * @param  list<array{int, int}>  $marks  the matches in the snippet, in order: where each starts and how long it is, in characters; one outside the text, or over an earlier one, is left out
     *
     * @since 2.0.0
     */
    public function __construct(
        public string $contentId,
        public string $snippet,
        public array $marks = [],
    ) {}
}
