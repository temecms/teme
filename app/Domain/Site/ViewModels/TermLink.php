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

use Closure;

/**
 * A term as a link: its name, its address, and its taxonomy's key.
 */
final readonly class TermLink
{
    /**
     * @param  string  $name  the term's name
     * @param  string  $url  the term's address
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
}
