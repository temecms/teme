<?php

/**
 * Asked when a reader searches the site, with the words they typed: a listener
 * returns the words to search for.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Search;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Transform;

/**
 * Asked when a reader searches the site, with the words they typed: a listener
 * returns the words to search for, such as a corrected spelling. The page
 * still shows what the reader typed. At most 200 characters are searched.
 * Needs search.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'search.read')]
final readonly class SearchWords implements Transform
{
    /**
     * @param  string  $words  the words as typed
     * @param  string|null  $language  the language searched, or null for the site's default
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $words,
        public ?string $language,
    ) {}

    /** @since 1.34.0 */
    public static function valueType(): string
    {
        return 'string';
    }

    /** @since 1.34.0 */
    public function value(): mixed
    {
        return $this->words;
    }
}
