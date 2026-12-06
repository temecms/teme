<?php

/**
 * An AI service that turns texts into vectors (issue 948): how many
 * dimensions each of its embedding models makes, the most texts one request
 * may hold, and the request itself. Kept apart from AiProvider, so a service
 * that makes none needs nothing new.
 *
 * @package Teme
 * @since   1.19.0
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

    /** Texts to be found: stored articles. */
    public const string DOCUMENT = 'document';

    /** Texts that look for others: a search's words. */
    public const string QUERY = 'query';

    /**
     * Sends the texts in one request to exactly this model, waiting at most
     * the timeout, telling a service that asks whether they are documents or
     * queries. Any failure is an AiFailure, never carrying the service's
     * words or the texts.
     *
     * @param  list<string>  $texts
     * @param  string  $inputType  self::DOCUMENT or self::QUERY
     *
     * @throws AiFailure
     */
    public function embed(array $texts, string $model, int $dimensions, int $timeoutSeconds = 30, string $inputType = self::DOCUMENT): AiVectors;
}
