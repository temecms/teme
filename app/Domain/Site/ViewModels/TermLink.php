<?php

/**
 * A term as a link: its name, its address, and its taxonomy's key.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Site\TermAncestors;
use Closure;

/**
 * A term as a link: its name, its address, and its taxonomy's key.
 */
final readonly class TermLink
{
    /**
     * @param  string  $name  the term's name
     * @param  string  $url  the term's address, site-relative
     * @param  string  $taxonomy  the key of the term's taxonomy
     * @param  Closure(): int|null  $counted  reads how many published items its page lists
     * @param  string|null  $id  the term's ID, which `<x-teme::items>` takes as `:term`; it stays the same when the term is renamed
     */
    public function __construct(
        public string $name,
        public string $url,
        public string $taxonomy,
        private ?Closure $counted = null,
        public ?string $id = null,
    ) {}

    /**
     * How many published items the term's own page lists (issue 1405). Read
     * when first asked for, never otherwise.
     *
     * @since 3.1.0
     */
    public function count(): int
    {
        return $this->counted === null ? 0 : ($this->counted)();
    }

    /**
     * The terms it is under, the top one first, its parent last: `ancestors()[0] ?? $term` is the section it belongs to. None for a top term, and in a taxonomy whose terms don't nest. Read when first asked for, for every term the page links to at once.
     *
     * @return list<TermLink>
     *
     * @since 5.0.0
     */
    public function ancestors(): array
    {
        return $this->id === null ? [] : app(TermAncestors::class)->of($this->taxonomy, $this->id);
    }
}
