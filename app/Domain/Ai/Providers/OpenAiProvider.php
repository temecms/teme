<?php

/**
 * OpenAI (I-315): its key, label, place in Settings › AI, its laravel/ai
 * driver, where Check key asks, how it is told to reason as little as it
 * can, and how its web search reports itself (issue 862). It caches by itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

final class OpenAiProvider extends LibraryProvider
{
    public function key(): string
    {
        return 'openai';
    }

    public function label(): string
    {
        return 'OpenAI';
    }

    public function order(): int
    {
        return 110;
    }

    protected function driver(): string
    {
        return 'openai';
    }

    protected function checkUrl(): string
    {
        return 'https://api.openai.com/v1/models';
    }

    protected function keyHeaders(string $key): array
    {
        return ['Authorization' => "Bearer {$key}"];
    }

    // Low is the least every listed model accepts.
    protected function reasoningOptions(Reasoning $reasoning): array
    {
        return $reasoning === Reasoning::Lowest ? ['reasoning' => ['effort' => 'low']] : [];
    }

    // Each search is its own item in the answer's output.
    protected function searchesIn(array $answer): ?int
    {
        $output = $answer['output'] ?? null;

        return is_array($output) ? count(array_filter($output, fn (mixed $item): bool => is_array($item) && ($item['type'] ?? null) === 'web_search_call')) : null;
    }

    // A citation marks the stretch of the answer's own text it supports, which is kept as its cited text: OpenAI gives no quote from the page.
    protected function citationsIn(array $answer): array
    {
        $citations = [];

        foreach (is_array($answer['output'] ?? null) ? $answer['output'] : [] as $item) {
            foreach (is_array($item) && is_array($item['content'] ?? null) ? $item['content'] : [] as $part) {
                $text = is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '';

                foreach (is_array($part) && is_array($part['annotations'] ?? null) ? $part['annotations'] : [] as $note) {
                    if (! is_array($note) || ($note['type'] ?? null) !== 'url_citation') {
                        continue;
                    }

                    $start = is_int($note['start_index'] ?? null) ? $note['start_index'] : 0;
                    $end = is_int($note['end_index'] ?? null) ? $note['end_index'] : $start;
                    $citations[] = ['url' => $note['url'] ?? null, 'title' => $note['title'] ?? null, 'cited' => $end > $start ? mb_substr($text, $start, $end - $start) : ''];
                }
            }
        }

        return $citations;
    }
}
