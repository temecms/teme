<?php

/**
 * Voyage AI (issue 948), used for Meaning only: its key, label, place in
 * Settings › AI, its laravel/ai driver, where Check key asks, and the most
 * texts its largest model takes in one request.
 *
 * @package Teme
 * @since   next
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

    // A request to voyage-4-large holds at most 120,000 tokens; 50 of Meaning's texts of about 2,000 tokens fit.
    public function mostTextsToEmbed(string $model): int
    {
        return $model === 'voyage-4-large' ? 50 : 100;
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
