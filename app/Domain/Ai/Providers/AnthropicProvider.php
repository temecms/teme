<?php

/**
 * Anthropic (I-315): its key, label, place in Settings › AI, its laravel/ai
 * driver, where Check key asks, how it is told to reason as little as it
 * can and to cache what it is sent again, and how its web search reports
 * itself (issue 862).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use Illuminate\Http\Client\RequestException;

final class AnthropicProvider extends LibraryProvider
{
    public function key(): string
    {
        return 'anthropic';
    }

    public function label(): string
    {
        return 'Anthropic';
    }

    public function order(): int
    {
        return 100;
    }

    protected function driver(): string
    {
        return 'anthropic';
    }

    protected function checkUrl(): string
    {
        return 'https://api.anthropic.com/v1/models';
    }

    protected function keyHeaders(string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
    }

    // Effort steers its adaptive thinking; some of its models refuse to switch thinking off, so Teme never asks.
    // It caches only when asked (issue 863): the request's end is marked here and its instructions by
    // RequestAgent, so the next request that starts the same reads them for less.
    protected function reasoningOptions(Reasoning $reasoning): array
    {
        return [
            'cache_control' => ['type' => 'ephemeral'],
            ...($reasoning === Reasoning::Lowest ? ['output_config' => ['effort' => 'low']] : []),
        ];
    }

    protected function searchesIn(array $answer): ?int
    {
        $searches = $answer['usage']['server_tool_use']['web_search_requests'] ?? null;

        return is_int($searches) ? $searches : null;
    }

    protected function citationsIn(array $answer): array
    {
        $citations = [];

        foreach (is_array($answer['content'] ?? null) ? $answer['content'] : [] as $block) {
            if (! is_array($block) || ($block['type'] ?? null) !== 'text') {
                continue;
            }

            foreach (is_array($block['citations'] ?? null) ? $block['citations'] : [] as $citation) {
                if (is_array($citation) && ($citation['type'] ?? null) === 'web_search_result_location') {
                    $citations[] = ['url' => $citation['url'] ?? null, 'title' => $citation['title'] ?? null, 'cited' => $citation['cited_text'] ?? null];
                }
            }
        }

        return $citations;
    }

    // An organisation can switch web search off; the request is then refused with
    // a 400 that says so. Its words are read here and never kept.
    protected function searchSwitchedOff(RequestException $exception): bool
    {
        $message = strtolower((string) $exception->response->json('error.message'));

        return str_contains($message, 'web search') && (str_contains($message, 'not enabled') || str_contains($message, 'disabled'));
    }
}
