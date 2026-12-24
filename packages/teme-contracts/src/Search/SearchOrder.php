<?php

/**
 * Asked with one page of a search's results: a listener returns them in the
 * order to show.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Search;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Transform;

/**
 * Asked with one page of a search's results, by the items' IDs: a listener
 * returns the IDs in the order to show, and may leave some out. An ID that
 * wasn't among them is ignored, so a listener can't show an item the search
 * didn't find. Needs search.read.
 *
 * @since next
 */
#[HookContract(capability: 'search.read')]
final readonly class SearchOrder implements Transform
{
    /**
     * @param  string  $words  the words that were searched for
     * @param  int  $page  which page of the results it is, from 1
     * @param  list<string>  $ids  the items found, best first
     *
     * @since next
     */
    public function __construct(
        public string $words,
        public int $page,
        public array $ids,
    ) {}

    /** @since next */
    public static function valueType(): string
    {
        return 'list';
    }

    /** @since next */
    public function value(): mixed
    {
        return $this->ids;
    }
}
