<?php

/**
 * OpenRouter (I-315): its key, label, place in Settings › AI, its laravel/ai
 * driver, where Check key asks, how it is told to reason as little as it
 * can, and how its web search reports itself (issue 862).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

final class OpenRouterProvider extends LibraryProvider
{
    public function key(): string
    {
        return 'openrouter';
    }

    public function label(): string
    {
        return 'OpenRouter';
    }

    public function order(): int
    {
        return 130;
    }

    protected function driver(): string
    {
        return 'openrouter';
    }

    protected function checkUrl(): string
    {
        return 'https://openrouter.ai/api/v1/key';
    }

    protected function keyHeaders(string $key): array
    {
        return ['Authorization' => "Bearer {$key}"];
    }

    // One control for every model it routes.
    protected function reasoningOptions(Reasoning $reasoning): array
    {
        return match ($reasoning) {
            Reasoning::Lowest => ['reasoning' => ['effort' => 'low']],
            Reasoning::Off => ['reasoning' => ['enabled' => false]],
            Reasoning::None => [],
        };
    }

    protected function searchesIn(array $answer): ?int
    {
        $searches = $answer['usage']['server_tool_use']['web_search_requests'] ?? null;

        return is_int($searches) ? $searches : null;
    }

    protected function citationsIn(array $answer): array
    {
        $citations = [];

        foreach (is_array($answer['choices'] ?? null) ? $answer['choices'] : [] as $choice) {
            $notes = is_array($choice) ? ($choice['message']['annotations'] ?? null) : null;

            foreach (is_array($notes) ? $notes : [] as $note) {
                $cited = is_array($note) && ($note['type'] ?? null) === 'url_citation' && is_array($note['url_citation'] ?? null) ? $note['url_citation'] : null;

                if ($cited !== null) {
                    $citations[] = ['url' => $cited['url'] ?? null, 'title' => $cited['title'] ?? null, 'cited' => $cited['content'] ?? null];
                }
            }
        }

        return $citations;
    }
}
