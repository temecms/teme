<?php

/**
 * One top-level block of an article's body, as a template reads it from
 * `$page->blocks` and `$page->parts`, or one card of a region: the node's
 * type, its attributes and its HTML.
 *
 * @package Teme
 * @since   1.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

/**
 * One top-level block of an article's body or of a region: a paragraph, a
 * heading, a list or a card, as the page draws it, or what a plugin placed
 * between two of them.
 */
final readonly class Block
{
    /**
     * @param  string  $type  the node's type, such as "paragraph", "heading" or "image"; an empty string for what a plugin placed
     * @param  array<string, mixed>  $attrs  the node's attributes: a heading's `level`, an image's media and alt, a card's own, with the defaults it declares
     * @param  string  $html  the block drawn as HTML, by the renderer the body is drawn by
     * @param  bool  $inserted  whether a plugin placed it, such as an ad: move it or wrap it, and leave its HTML as it is
     */
    public function __construct(
        public string $type,
        public array $attrs,
        public string $html,
        public bool $inserted = false,
    ) {}
}
