<?php

declare(strict_types=1);

use App\Domain\Ai\Agent\RunSession;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiMessage;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\AiRequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Ai\EchoTool;

// A run with tools through the library's own loop (issue 976): rounds, tool calls and the standing check between them.

uses(RefreshDatabase::class);

/**
 * A reply in which Anthropic's model calls a tool.
 *
 * @return array<string, mixed>
 */
function toolUseReply(string $tool, array $input, int $inputTokens = 100): array
{
    $reply = aiReply('anthropic', ['input' => $inputTokens, 'output' => 20, 'finish' => 'tool_use']);
    $reply['content'] = [['type' => 'tool_use', 'id' => 'toolu_'.md5($tool.json_encode($input)), 'name' => $tool, 'input' => $input]];

    return $reply;
}

/**
 * A run's request, with its session, for the one echo tool.
 *
 * @return array{0: AiRequest, 1: RunSession, 2: EchoTool}
 */
function runRequest(int $rounds = 3, ?Closure $standing = null): array
{
    $echo = new EchoTool;
    $session = new RunSession('01k00000000000000000000000', '1', 'scribe', ['test.echo' => $echo], $rounds, $standing ?? fn (): ?string => null, CarbonImmutable::now()->addMinutes(10));
    $request = new AiRequest('claude-sonnet-5-5', [AiMessage::system('Help.'), AiMessage::user('<input name="question">What is new?</input>')], 500, 60, long: true, run: $session);

    return [$request, $session, $echo];
}

it('takes the rounds through the library: the model calls a tool, gets its answer, then writes', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(toolUseReply('test_echo', ['text' => 'hello']))->push(aiReply('anthropic', ['text' => 'Nothing is new.', 'input' => 300, 'output' => 30]))]);
    [$request, $session, $echo] = runRequest();

    $result = app(AiProviders::class)->find('anthropic')?->complete($request);

    // The tool is offered by a name every service accepts, with its description and its arguments.
    Http::assertSent(fn (Request $sent): bool => data_get($sent->data(), 'tools.0.name') === 'test_echo'
        && data_get($sent->data(), 'tools.0.input_schema.properties.text.type') === 'string');
    Http::assertSentCount(2);

    expect($result?->text)->toBe('Nothing is new.')
        ->and($session->rounds)->toBe(2)
        ->and($session->stop)->toBeNull()
        ->and(count($echo->ran))->toBe(1)
        ->and($echo->ran[0]->round)->toBe(1)
        ->and([$session->usage()->input, $session->usage()->output])->toBe([400, 50])
        ->and([$result?->usage->input, $result?->usage->output])->toBe([400, 50])
        ->and($session->calls()[0]->tool)->toBe('test.echo');
});

it('stops at the round limit when the model still wants tools, without running them', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(toolUseReply('test_echo', ['text' => 'one']))->push(toolUseReply('test_echo', ['text' => 'two']))]);
    [$request, $session, $echo] = runRequest(rounds: 2);

    $result = app(AiProviders::class)->find('anthropic')?->complete($request);

    expect($session->stop)->toBe('limit')
        ->and($session->rounds)->toBe(2)
        ->and(count($echo->ran))->toBe(1)
        ->and($result?->text)->toBe('');
});

it('asks the standing check before every round after the first, and stops when it says so', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(toolUseReply('test_echo', ['text' => 'one']))->push(aiReply('anthropic'))]);
    $asked = [];
    [$request, $session, $echo] = runRequest(standing: function (int $taken) use (&$asked): ?string {
        $asked[] = $taken;

        return 'site-budget';
    });

    $result = app(AiProviders::class)->find('anthropic')?->complete($request);

    Http::assertSentCount(1);

    expect($asked)->toBe([1])
        ->and($session->stop)->toBe('budget')
        ->and($session->rounds)->toBe(1)
        ->and(count($echo->ran))->toBe(1)
        ->and($result?->text)->toBe('');
});

it('carries the tokens of the finished rounds on a failure after a round', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(toolUseReply('test_echo', ['text' => 'one']))->push(['error' => ['type' => 'overloaded_error', 'message' => 'secret words']], 529)]);
    [$request, $session] = runRequest();

    try {
        app(AiProviders::class)->find('anthropic')?->complete($request);
        $this->fail('The run didn’t fail.');
    } catch (AiFailure $failure) {
        expect($failure->usage?->input)->toBe(100)->and($failure->getMessage())->not->toContain('secret');
    }

    expect($session->rounds)->toBe(2);
});

it('sends a run’s earlier assistant turns as the assistant’s', function (): void {
    aiKey('anthropic_key', 'sk-anthropic-test');
    Http::fake(['api.anthropic.com/*' => Http::response(aiReply('anthropic', ['text' => 'Again.']))]);
    $session = new RunSession('01k00000000000000000000000', '1', 'scribe', [], 2, fn (): ?string => null, CarbonImmutable::now()->addMinutes(10));
    $request = new AiRequest('claude-sonnet-5-5', [AiMessage::system('Help.'), AiMessage::user('First'), AiMessage::assistant('Answer.'), AiMessage::user('Second')], 500, 60, long: true, run: $session);

    app(AiProviders::class)->find('anthropic')?->complete($request);

    Http::assertSent(fn (Request $sent): bool => array_map(fn (array $message): string => $message['role'], $sent->data()['messages']) === ['user', 'assistant', 'user']);
});
