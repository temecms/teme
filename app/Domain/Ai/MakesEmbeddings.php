<?php

/**
 * An AI service that turns texts into vectors (issue 948): how many
 * dimensions each of its embedding models makes, the most texts one request
 * may hold, and the request itself. Kept apart from AiProvider, so a service
 * that makes none needs nothing new.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai;

interface MakesEmbeddings
{
    /**
     * Returns how many dimensions the model's vectors have, or null when
     * Teme doesn't know, so the model isn't offered for embeddings.
     */
    public function dimensionsOf(string $model): ?int;

    /**
     * Returns the most texts one of its requests to the model may hold.
     */
    public function mostTextsToEmbed(string $model): int;

    /**
     * Returns the most tokens one of its requests to the model may hold in
     * all, or null when the service sets no such limit below its texts'.
     */
    public function mostTokensToEmbed(string $model): ?int;

    /**
     * Sends the texts in one request to exactly this model, waiting at most
     * the timeout. Any failure is an AiFailure, never carrying the service's
     * words or the texts.
     *
     * @param  list<string>  $texts
     *
     * @throws AiFailure
     */
    public function embed(array $texts, string $model, int $dimensions, int $timeoutSeconds = 30): AiVectors;
}
