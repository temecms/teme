<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Ai\AiEmbeddings;
use Teme\Contracts\Ai\SiteEmbeddings;

/**
 * A plugin's embeddings door for tests: it answers with FakeEmbeddings'
 * vectors from one model, and keeps every request.
 */
final class FakeSiteEmbeddings implements SiteEmbeddings
{
    /** @var list<array{task: string, texts: list<string>, person: string, inputType: string}> */
    public array $sent = [];

    public function __construct(
        private string $provider = 'openai',
        private string $model = 'text-embedding-3-small',
        private int $dimensions = 64,
    ) {}

    public function embed(AiEmbed $embed, string $actingPersonId): AiEmbeddings
    {
        $this->sent[] = ['task' => $embed->task, 'texts' => $embed->texts, 'person' => $actingPersonId, 'inputType' => $embed->inputType];

        return new AiEmbeddings(
            array_map(fn (string $text): array => FakeEmbeddings::vector($text, $this->dimensions), $embed->texts),
            $this->provider,
            $this->model,
            $this->dimensions,
            10,
            1,
            'activity',
        );
    }
}
