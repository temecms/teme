<?php

/**
 * Turns texts into vectors through the site's own AI services, for core's
 * background work. It never falls back to another model, because vectors
 * from different models can't be compared (issue 948).
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

interface EmbedsTexts
{
    /**
     * The most texts one request may hold.
     */
    public const int MOST_TEXTS = 100;

    /**
     * Returns the embedding models the site's AI services with a saved key
     * offer, each with its dimensions and its price when known; empty when
     * none does.
     *
     * @return list<EmbeddingModel>
     */
    public function models(): array;

    /**
     * Sends up to 100 texts in one request to exactly this model, counts the
     * spend against the site's monthly budget, and records it in AI activity
     * without the texts.
     *
     * @param  list<string>  $texts  1 to 100 texts
     * @param  string  $model  provider:model, as EmbeddingModel::ref() names it
     *
     * @throws EmbeddingsPaused when the provider asks for fewer requests or the budget is reached
     */
    public function embed(array $texts, string $model): EmbeddedTexts;
}
