<?php

/**
 * Voyage AI (issue 948), used for Meaning only: its key, label, place in
 * Settings › AI, its laravel/ai driver, where Check key asks, and the most
 * tokens each of its models takes in one request.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

final class VoyageAiProvider extends EmbeddingsOnlyProvider
{
    public function key(): string
    {
        return 'voyageai';
    }

    public function label(): string
    {
        return 'Voyage AI';
    }

    public function order(): int
    {
        return 140;
    }

    // As https://docs.voyageai.com/docs/embeddings gives them, for all the texts of one request.
    public function mostTokensToEmbed(string $model): ?int
    {
        return match ($model) {
            'voyage-4-large' => 120_000,
            'voyage-4' => 320_000,
            'voyage-4-lite' => 1_000_000,
            default => null,
        };
    }

    // https://docs.voyageai.com/docs/embeddings: query or document; left out, neither.
    protected function embeddingOptions(string $model, int $dimensions, string $inputType): array
    {
        return ['input_type' => $inputType === self::QUERY ? 'query' : 'document'];
    }

    protected function driver(): string
    {
        return 'voyageai';
    }

    // It lists no models; listing one stored file costs nothing and needs the key.
    protected function checkUrl(): string
    {
        return 'https://api.voyageai.com/v1/files?limit=1';
    }

    protected function keyHeaders(string $key): array
    {
        return ['Authorization' => "Bearer {$key}"];
    }
}
