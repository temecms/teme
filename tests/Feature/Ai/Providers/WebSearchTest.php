<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiMessage;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\ModelRef;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Teme\Contracts\Ai\AiSource;

// Web search through the services' own tools (issue 862), and Anthropic's prompt cache (issue 863).

uses(RefreshDatabase::class);

/**
 * A long request that lets the service search the web at most $searches times.
 */
function searchRequest(string $model, int $searches = 3): AiRequest
{
    return new AiRequest($model, [
        AiMessage::system('Research the topic.'),
        AiMessage::user('<input name="topic">Harbour ferries</input>'),
    ], 200, 120, long: true, maxSearches: $searches);
}

it('lets Anthropic search with its tool, counting the searches it reports and keeping the pages it cites', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    $reply = aiReply('anthropic', ['input' => 1_000, 'output' => 100]);
    $reply['usage']['server_tool_use'] = ['web_search_requests' => 2];
    $reply['content'] = [
        ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'harbour ferries']],
        ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => [['type' => 'web_search_result', 'url' => 'https://example.org/uncited', 'title' => 'Not cited']]],
        ['type' => 'text', 'text' => 'Ferries run hourly.', 'citations' => [
            ['type' => 'web_search_result_location', 'url' => 'https://example.org/ferries', 'title' => 'Ferry times', 'cited_text' => 'Ferries leave every hour.'],
            ['type' => 'web_search_result_location', 'url' => 'javascript:alert(1)', 'title' => 'Not a page', 'cited_text' => 'x'],
        ]],
    ];
    Http::fake(['api.anthropic.com/*' => Http::response($reply)]);

    $result = app(AiProviders::class)->find('anthropic')?->complete(searchRequest('claude-sonnet-5-5'));

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'tools.0.type') === 'web_search_20250305'
        && data_get($request->data(), 'tools.0.max_uses') === 3);

    // $2 in and $10 out a million tokens is 3,000 micro-dollars; two searches at $10 a thousand add 20,000.
    expect($result?->usage->searches)->toBe(2)
        ->and($result?->sources)->toEqual([new AiSource('https://example.org/ferries', 'Ferry times', 'Ferries leave every hour.')])
        ->and(app(AiProviders::class)->cost(new ModelRef('anthropic', 'claude-sonnet-5-5'), $result?->usage ?? new AiUsage))->toBe(23_000);
});

it('lets OpenAI search with its tool, counting each search it ran and the text each citation marks', function (): void {
    aiKey('openai_key', 'sk-openai-test');
    $reply = aiReply('openai');
    $reply['output'] = [
        ['type' => 'web_search_call', 'id' => 'ws_1', 'status' => 'completed'],
        ['type' => 'web_search_call', 'id' => 'ws_2', 'status' => 'completed'],
        ['type' => 'message', 'id' => 'msg_test', 'role' => 'assistant', 'status' => 'completed', 'content' => [[
            'type' => 'output_text', 'text' => 'Ferries run hourly.',
            'annotations' => [['type' => 'url_citation', 'url' => 'https://example.org/ferries', 'title' => 'Ferry times', 'start_index' => 0, 'end_index' => 7]],
        ]]],
    ];
    Http::fake(['api.openai.com/*' => Http::response($reply)]);

    $result = app(AiProviders::class)->find('openai')?->complete(searchRequest('gpt-6-luna'));

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'tools.0.type') === 'web_search');

    expect($result?->usage->searches)->toBe(2)
        ->and($result?->sources)->toEqual([new AiSource('https://example.org/ferries', 'Ferry times', 'Ferries')]);
});

it('lets OpenRouter search with its tool, and counts the most allowed as run when it doesn’t say how many ran', function (): void {
    aiKey('openrouter_key', 'sk-openrouter-test');
    $reply = aiReply('openrouter');
    $reply['choices'][0]['message']['annotations'] = [['type' => 'url_citation', 'url_citation' => ['url' => 'https://example.org/ferries', 'title' => 'Ferry times', 'content' => 'Ferries leave every hour.']]];
    Http::fake(['openrouter.ai/*' => Http::response($reply)]);

    $result = app(AiProviders::class)->find('openrouter')?->complete(searchRequest('anthropic/claude-haiku-5.5', 4));

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'tools.0.type') === 'openrouter:web_search'
        && data_get($request->data(), 'tools.0.parameters.max_uses') === 4);

    expect($result?->usage->searches)->toBe(4)
        ->and($result?->sources)->toEqual([new AiSource('https://example.org/ferries', 'Ferry times', 'Ferries leave every hour.')]);
});

it('sends no search tool and counts no search when the request doesn’t search', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::response(aiReply('anthropic'))]);

    $result = app(AiProviders::class)->find('anthropic')?->complete(aiRequest('claude-sonnet-5-5'));

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'tools') === null);

    expect($result?->usage->searches)->toBe(0)
        ->and($result?->sources)->toBe([]);
});

it('refuses a search DeepSeek can’t do, sending nothing', function (): void {
    aiKey('deepseek_key', 'sk-deepseek-test');
    Http::fake();

    expect(fn () => app(AiProviders::class)->find('deepseek')?->complete(searchRequest('deepseek-flash')))
        ->toThrow(AiFailure::class, 'AI provider refused the request.');

    Http::assertNothingSent();
});

it('fails as search-off when Anthropic says web search is switched off, and as refused for any other 400, never with its words', function (string $message, string $type): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => $message]], 400)]);
    $caught = null;

    try {
        app(AiProviders::class)->find('anthropic')?->complete(searchRequest('claude-sonnet-5-5'));
    } catch (AiFailure $failure) {
        $caught = $failure;
    }

    expect($caught?->type)->toBe(AiFailureType::from($type))
        ->and($caught?->getPrevious())->toBeNull()
        ->and((string) $caught?->getMessage())->not->toContain('harbour');
})->with([
    'search switched off' => ['Web search is not enabled for your organization. Your draft says: the harbour plan', 'search-off'],
    'another refusal' => ['Your draft says: the harbour plan', 'refused'],
]);

it('asks Anthropic to cache the request’s instructions and its end, and asks no other service', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    aiKey('openai_key', 'sk-openai-test');
    Http::fake(['api.anthropic.com/*' => Http::response(aiReply('anthropic', ['text' => '{"alt":"A ferry"}'])), 'api.openai.com/*' => Http::response(aiReply('openai'))]);

    app(AiProviders::class)->find('anthropic')?->complete(aiRequest('claude-sonnet-5-5'));
    app(AiProviders::class)->find('anthropic')?->complete(aiRequest('claude-sonnet-5-5', ['type' => 'object', 'properties' => ['alt' => ['type' => 'string']], 'required' => ['alt']]));
    app(AiProviders::class)->find('openai')?->complete(aiRequest('gpt-6-luna'));

    $sent = Http::recorded()->map(fn (array $pair): array => [
        parse_url($pair[0]->url(), PHP_URL_HOST),
        data_get($pair[0]->data(), 'cache_control.type'),
        data_get($pair[0]->data(), 'system.0.cache_control.type'),
        str_contains($pair[0]->body(), 'cache_control'),
    ])->all();

    expect($sent)->toBe([
        ['api.anthropic.com', 'ephemeral', 'ephemeral', true],
        ['api.anthropic.com', 'ephemeral', 'ephemeral', true],
        ['api.openai.com', null, null, false],
    ]);
});
