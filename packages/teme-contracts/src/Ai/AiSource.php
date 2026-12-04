<?php

/**
 * One web page an answer drew on, as the AI service cited it: its address,
 * its title, and the text it quoted.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * One web page an answer drew on, as the AI service cited it while searching
 * the web for a task that needs web-search: its address, its title when the
 * service gave one, and the text it quoted from it when it gave that.
 *
 * @since 1.11.0
 */
final readonly class AiSource
{
    /**
     * @param  string  $url  the page's address, http or https
     * @param  string  $title  the page's title; empty when the service gave none
     * @param  string  $citedText  the text the answer quoted from it; empty when the service gave none. From OpenAI it is the stretch of the answer's own text the citation supports, not a quote from the page.
     *
     * @since 1.11.0
     */
    public function __construct(
        public string $url,
        public string $title = '',
        public string $citedText = '',
    ) {}
}
