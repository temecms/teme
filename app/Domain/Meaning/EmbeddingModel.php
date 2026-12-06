<?php

/**
 * An embedding model one of the site's AI services offers: its provider,
 * its id, how many dimensions its vectors have, and its price when known.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

final readonly class EmbeddingModel
{
    /**
     * @param  int|null  $pricePerMillion  whole micro-dollars per million input tokens; null when the price isn't known
     */
    public function __construct(
        public string $provider,
        public string $model,
        public string $label,
        public int $dimensions,
        public ?int $pricePerMillion,
    ) {}

    /**
     * Returns the model as a setting names it: provider:model.
     */
    public function ref(): string
    {
        return "{$this->provider}:{$this->model}";
    }
}
