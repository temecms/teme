<?php

/**
 * One set of vectors the site has made: the provider, model, dimensions and
 * recipe version that made them, where it stands, and how far it has got.
 * Vectors from two spaces are never compared (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

final readonly class EmbeddingSpace
{
    public function __construct(
        public int $id,
        public string $provider,
        public string $model,
        public int $dimensions,
        public int $recipe,
        public SpaceState $state,
        public int $itemsDone,
        public int $itemsWanted,
    ) {}

    /**
     * Returns the space's name as plugins see it, such as
     * openai:text-embedding-3-small:1536:r1.
     */
    public function name(): string
    {
        return "{$this->provider}:{$this->model}:{$this->dimensions}:r{$this->recipe}";
    }
}
