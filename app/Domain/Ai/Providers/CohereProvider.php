<?php

/**
 * Cohere (issue 948), used for Meaning only: its key, label, place in
 * Settings › AI, its laravel/ai driver, where Check key asks, the most texts
 * its embeddings request holds, and the dimensions it is told to make.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

final class CohereProvider extends EmbeddingsOnlyProvider
{
    public function key(): string
    {
        return 'cohere';
    }

    public function label(): string
    {
        return 'Cohere';
    }

    public function order(): int
    {
        return 150;
    }

    // Its embed request holds at most 96 texts.
    public function mostTextsToEmbed(string $model): int
    {
        return 96;
    }

    protected function driver(): string
    {
        return 'cohere';
    }

    protected function checkUrl(): string
    {
        return 'https://api.cohere.com/v1/models?page_size=1';
    }

    protected function keyHeaders(string $key): array
    {
        return ['Authorization' => "Bearer {$key}"];
    }

    // laravel/ai sends Cohere no dimensions, and always the document form; https://docs.cohere.com/reference/embed names the query form.
    protected function embeddingOptions(string $model, int $dimensions, string $inputType): array
    {
        return ['output_dimension' => $dimensions, 'input_type' => $inputType === self::QUERY ? 'search_query' : 'search_document'];
    }
}
