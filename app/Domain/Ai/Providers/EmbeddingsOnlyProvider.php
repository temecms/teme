<?php

/**
 * An AI service Teme uses for Meaning only (issue 948): its key in Settings ›
 * AI, as every service's, and its embedding models from Teme's list, but no
 * other model, and never a chat request.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResult;

abstract class EmbeddingsOnlyProvider extends LibraryProvider
{
    public function usedFor(): ?string
    {
        return __('Used for Meaning only.');
    }

    public function models(): array
    {
        return ShippedModels::for($this->key());
    }

    // Only its key: another model would need its dimensions, which Teme can't know.
    public function settings(): array
    {
        return array_slice(parent::settings(), 0, 1);
    }

    public function problems(array $values): array
    {
        return [];
    }

    // Nothing is sent: no task asks it to write.
    public function complete(AiRequest $request): AiResult
    {
        throw AiFailure::refused();
    }

    protected function reasoningOptions(Reasoning $reasoning): array
    {
        return [];
    }

    protected function searchesTheWeb(): bool
    {
        return false;
    }
}
