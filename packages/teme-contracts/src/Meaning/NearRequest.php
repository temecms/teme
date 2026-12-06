<?php

/**
 * What a plugin asks for nearby items: how many, of which types, in which
 * language, which to leave out, and how close they must be.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

use InvalidArgumentException;

/**
 * What a plugin asks for nearby items: how many, of which types, in which
 * language, which to leave out, and how close they must be.
 *
 * @since 1.19.0
 */
final readonly class NearRequest
{
    /**
     * The most hits one request may ask for.
     *
     * @since 1.19.0
     */
    public const int MOST = 50;

    /**
     * The most items one request may leave out.
     *
     * @since 1.19.0
     */
    public const int MOST_EXCLUDED = 500;

    /**
     * @param  int  $limit  1 to 50
     * @param  list<string>|null  $types  content type keys; null means every type the site marks searchable
     * @param  string|null  $language  as stored; null means the item's own, or the site's default for a text
     * @param  list<string>  $excludeIds  at most 500 content IDs never to return
     * @param  float|null  $minSimilarity  the lowest cosine similarity a hit may have, -1 to 1
     *
     * @throws InvalidArgumentException for a value outside these bounds
     *
     * @since 1.19.0
     */
    public function __construct(
        public int $limit = 10,
        public ?array $types = null,
        public ?string $language = null,
        public array $excludeIds = [],
        public ?float $minSimilarity = null,
    ) {
        if ($limit < 1 || $limit > self::MOST) {
            throw new InvalidArgumentException('A request for nearby items asks for 1 to 50.');
        }

        if (count($excludeIds) > self::MOST_EXCLUDED) {
            throw new InvalidArgumentException('A request for nearby items leaves out at most 500 items.');
        }

        if ($minSimilarity !== null && ($minSimilarity < -1.0 || $minSimilarity > 1.0)) {
            throw new InvalidArgumentException('A request for nearby items sets its lowest similarity between -1 and 1.');
        }
    }
}
