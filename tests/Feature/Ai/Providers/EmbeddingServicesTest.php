<?php

declare(strict_types=1);

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiProviders;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\Embeddings\EmbeddingCall;
use App\Domain\Ai\MakesEmbeddings;
use App\Domain\Ai\ModelRef;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Providers\CohereProvider;
use App\Domain\Ai\Providers\ShippedModels;
use App\Domain\Ai\Providers\VoyageAiProvider;
use App\Domain\Ai\Queries\AiSettingsScreen;
use App\Domain\Meaning\EmbeddingModel;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
});

it('adds Voyage AI and Cohere as AI services for embeddings, each after the four with its own key (issue 948)', function (): void {
    $sections = array_map(fn ($section): array => [$section->order(), $section->key(), $section->label()], app(AiSettings::class)->ordered());

    expect(array_values(array_filter($sections, fn (array $section): bool => in_array($section[1], ['voyageai', 'cohere'], true))))
        ->toBe([[140, 'voyageai', 'Voyage AI'], [150, 'cohere', 'Cohere']])
        ->and(app(AiProviders::class)->find('voyageai'))->toBeInstanceOf(VoyageAiProvider::class)
        ->and(app(AiProviders::class)->find('cohere'))->toBeInstanceOf(CohereProvider::class);

    foreach (['voyageai' => ['Voyage AI', 'TEME_AI_VOYAGEAI_KEY'], 'cohere' => ['Cohere', 'TEME_AI_COHERE_KEY']] as $key => [$label, $variable]) {
        $setting = app(SettingsRegistry::class)->find('ai')?->setting("{$key}_key");

        expect($setting?->label)->toBe("{$label} API key")
            ->and($setting?->env)->toBe($variable)
            ->and(app(SettingsRegistry::class)->find('ai')?->setting("{$key}_other_model"))->toBeNull();
    }
});

it('shows each new service as a tab with its key and nothing else, used for Meaning only, never sending the key (issue 948)', function (): void {
    aiKey('voyageai_key', 'pa-voyage-never-shown');

    $data = app(AiSettingsScreen::class)->data($this->admin);
    $voyage = aisSection($data, 'service', 'voyageai');
    $cohere = aisSection($data, 'service', 'cohere');

    expect($voyage['label'])->toBe('Voyage AI')
        ->and($voyage['state'])->toBe('set')
        ->and($voyage['fields'])->toBe([])
        ->and($voyage['usedFor'])->toBe('Used for Meaning only.')
        ->and($cohere['state'])->toBe('not-set')
        ->and($cohere['usedFor'])->toBe('Used for Meaning only.')
        ->and(aisSection($data, 'service', 'openai')['usedFor'])->toBeNull()
        ->and((string) json_encode($data))->not->toContain('pa-voyage-never-shown');
});

it('lists their embedding models, each with its dimensions and, where the service publishes one, its price (issue 948)', function (): void {
    expect(array_map(fn ($model): string => $model->id, ShippedModels::for('voyageai')))->toBe(['voyage-4-large', 'voyage-4', 'voyage-4-lite'])
        ->and(array_map(fn ($model): string => $model->id, ShippedModels::for('cohere')))->toBe(['embed-v4.0', 'embed-v5.0-pro', 'embed-v5.0-fast'])
        ->and(array_filter([...ShippedModels::for('voyageai'), ...ShippedModels::for('cohere')], fn ($model): bool => $model->capabilities !== [AiCapability::Embeddings]))->toBe([])
        ->and(ShippedModels::dimensions('voyageai', 'voyage-4'))->toBe(1024)
        ->and(ShippedModels::dimensions('cohere', 'embed-v4.0'))->toBe(1536)
        ->and(ShippedModels::dimensions('openai', 'text-embedding-3-small'))->toBe(1536)
        ->and(ShippedModels::dimensions('openai', 'gpt-6-luna'))->toBeNull();

    foreach (ShippedModels::LIST as $row) {
        expect(in_array('embeddings', $row['can'], true))->toBe(isset($row['dimensions']), "{$row['provider']}:{$row['id']} has dimensions exactly when it makes embeddings");
    }
});

it('offers a site with only a Voyage AI key that service’s embedding models, priced per million tokens (issue 948)', function (): void {
    aiKey('voyageai_key', 'pa-voyage-test');

    $models = app(EmbedsTexts::class)->models();

    expect(array_map(fn (EmbeddingModel $model): array => [$model->ref(), $model->label, $model->dimensions, $model->pricePerMillion], $models))->toBe([
        ['voyageai:voyage-4-large', 'Voyage AI: Voyage 4 large', 1024, 120_000],
        ['voyageai:voyage-4', 'Voyage AI: Voyage 4', 1024, 60_000],
        ['voyageai:voyage-4-lite', 'Voyage AI: Voyage 4 lite', 1024, 20_000],
    ]);
});

it('offers a site with only a Cohere key that service’s models, priced where Cohere’s pricing page prices them (issue 948)', function (): void {
    aiKey('cohere_key', 'co-test');

    expect(array_map(fn (EmbeddingModel $model): array => [$model->ref(), $model->dimensions, $model->pricePerMillion], app(EmbedsTexts::class)->models()))->toBe([
        ['cohere:embed-v4.0', 1536, null],
        ['cohere:embed-v5.0-pro', 2048, 120_000],
        ['cohere:embed-v5.0-fast', 2048, 80_000],
    ]);
});

it('offers no embedding model to a site with only an Anthropic or a DeepSeek key (issue 948)', function (string $key): void {
    aiKey($key, 'sk-test');

    expect(app(EmbedsTexts::class)->models())->toBe([]);
})->with(['Anthropic' => ['anthropic_key'], 'DeepSeek' => ['deepseek_key']]);

it('never offers another model an administrator added, since Teme doesn’t know its dimensions (issue 948)', function (): void {
    aiKey('openai_key', 'sk-test');
    cmSettings(['openai_other_model' => 'text-embedding-4', 'openai_other_abilities' => ['embeddings']], AiSettings::KEY);

    expect(array_map(fn (EmbeddingModel $model): string => $model->ref(), app(EmbedsTexts::class)->models()))
        ->toBe(['openai:text-embedding-3-small', 'openai:text-embedding-3-large']);
});

it('never answers a chat request through a service used for embeddings only (issue 948)', function (): void {
    aiKey('voyageai_key', 'pa-voyage-test');
    Http::fake();

    expect(fn () => app(VoyageAiProvider::class)->complete(aiRequest('voyage-4')))->toThrow(AiFailure::class);

    Http::assertNothingSent();
});

it('embeds through a site with only a Voyage AI key, asking for the model’s own dimensions and costing its price (issue 948)', function (): void {
    aiKey('voyageai_key', 'pa-voyage-never-logged');
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.json_encode($message->context);
    });
    Http::fake(['api.voyageai.com/*' => Http::response([
        'data' => [['embedding' => array_fill(0, 1024, 0.25), 'index' => 0], ['embedding' => array_fill(0, 1024, 0.5), 'index' => 1]],
        'usage' => ['total_tokens' => 1_000],
    ])]);

    $made = app(EmbedsTexts::class)->embed(['Ferries', 'Harbours'], 'voyageai:voyage-4');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.voyageai.com/v1/embeddings'
        && $request['model'] === 'voyage-4' && $request['input'] === ['Ferries', 'Harbours'] && $request['output_dimension'] === 1024 && $request['input_type'] === 'document'
        && $request->hasHeader('Authorization', 'Bearer pa-voyage-never-logged'));

    expect(count($made->vectors))->toBe(2)
        ->and(count($made->vectors[1]))->toBe(1024)
        ->and($made->vectors[1][0])->toBe(0.5)
        ->and([$made->provider, $made->model, $made->dimensions, $made->inputTokens, $made->costMicrounits])->toBe(['voyageai', 'voyage-4', 1024, 1_000, 60])
        ->and(AiActivity::query()->sole()->cost_microunits)->toBe(60)
        ->and(implode("\n", $logged))->not->toContain('pa-voyage-never-logged');
});

it('embeds through a site with only a Cohere key, telling it the dimensions and recording tokens without a cost (issue 948)', function (): void {
    aiKey('cohere_key', 'co-never-logged');
    Http::fake(['api.cohere.com/*' => Http::response([
        'embeddings' => ['float' => [array_fill(0, 1536, 0.1)]],
        'meta' => ['billed_units' => ['input_tokens' => 300]],
    ])]);

    $made = app(EmbedsTexts::class)->embed(['Ferries'], 'cohere:embed-v4.0');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.cohere.com/v2/embed'
        && $request['model'] === 'embed-v4.0' && $request['texts'] === ['Ferries'] && $request['output_dimension'] === 1536 && $request['input_type'] === 'search_document');

    expect([$made->dimensions, $made->inputTokens, $made->costMicrounits])->toBe([1536, 300, null])
        ->and(AiActivity::query()->sole()->only(['input_tokens', 'cost_microunits']))->toEqual(['input_tokens' => 300, 'cost_microunits' => null]);
});

it('sends Cohere 100 texts in two requests, since it takes at most 96, and records one line (issue 948)', function (): void {
    aiKey('cohere_key', 'co-test');
    Http::fake(fn (Request $request) => Http::response([
        'embeddings' => ['float' => array_fill(0, count($request['texts']), array_fill(0, 1536, 0.1))],
        'meta' => ['billed_units' => ['input_tokens' => count($request['texts'])]],
    ]));

    $made = app(EmbedsTexts::class)->embed(array_map(fn (int $number): string => "Article {$number}", range(1, 100)), 'cohere:embed-v4.0');

    Http::assertSentCount(2);

    expect(count($made->vectors))->toBe(100)
        ->and($made->inputTokens)->toBe(100)
        ->and(AiActivity::query()->count())->toBe(1);
});

it('refuses vectors of the wrong size, recording the failure and the tokens billed (issue 948)', function (): void {
    aiKey('openai_key', 'sk-test');
    Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => [0.1, 0.2], 'index' => 0]], 'usage' => ['prompt_tokens' => 7]])]);

    expect(fn () => app(EmbedsTexts::class)->embed(['Ferries'], 'openai:text-embedding-3-small'))->toThrow(AiFailure::class);

    expect(AiActivity::query()->sole()->only(['outcome', 'input_tokens']))->toEqual(['outcome' => AiOutcome::Failed, 'input_tokens' => 7]);
});

it('tells the caller to pause when the service answers too many requests (issue 948)', function (): void {
    aiKey('openai_key', 'sk-test');
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Slow down']], 429, ['retry-after' => '12'])]);

    try {
        app(EmbedsTexts::class)->embed(['Ferries'], 'openai:text-embedding-3-small');
        test()->fail('The call didn’t pause.');
    } catch (EmbeddingsPaused $paused) {
        expect($paused->reason)->toBe('rate-limited');
    }

    expect(AiActivity::query()->sole()->error_type)->toBe(AiFailureType::RateLimited);
});

it('sizes voyage-4-large’s requests by its 120,000 tokens, not by a count of texts (issue 948)', function (): void {
    aiKey('voyageai_key', 'pa-test');
    Http::fake(fn (Request $request) => Http::response([
        'data' => array_map(fn (int $index): array => ['embedding' => array_fill(0, 1024, 0.1), 'index' => $index], array_keys($request['input'])),
        'usage' => ['total_tokens' => count($request['input'])],
    ]));

    // About 2,000 tokens each, by Teme's careful estimate of one a three bytes.
    $made = app(EmbedsTexts::class)->embed(array_map(fn (int $number): string => str_pad("Article {$number} ", 6_000, 'x'), range(1, 100)), 'voyageai:voyage-4-large');

    $sizes = [];
    Http::assertSent(function (Request $request) use (&$sizes): bool {
        $sizes[] = count($request['input']);

        return true;
    });

    expect($sizes)->toBe([60, 40])
        ->and(count($made->vectors))->toBe(100);
});

it('tells Voyage AI and Cohere when texts are a search’s words rather than articles (issue 948)', function (string $key, string $ref, string $host, array $answer, string $sent): void {
    aiKey("{$key}_key", 'sk-test');
    Http::fake(["{$host}/*" => Http::response($answer)]);
    $call = app(EmbeddingCall::class);
    $model = $call->model(ModelRef::parse($ref) ?? throw new RuntimeException('No model.')) ?? throw new RuntimeException('Not offered.');

    $call->embed(['ferries near me'], $model, 'meaning', inputType: MakesEmbeddings::QUERY);

    Http::assertSent(fn (Request $request): bool => $request['input_type'] === $sent);
})->with([
    'Voyage AI' => ['voyageai', 'voyageai:voyage-4-lite', 'api.voyageai.com', ['data' => [['embedding' => array_fill(0, 1024, 0.1), 'index' => 0]], 'usage' => ['total_tokens' => 3]], 'query'],
    'Cohere' => ['cohere', 'cohere:embed-v5.0-fast', 'api.cohere.com', ['embeddings' => ['float' => [array_fill(0, 2048, 0.1)]], 'meta' => ['billed_units' => ['input_tokens' => 3]]], 'search_query'],
]);

it('embeds texts only as documents or queries (issue 948)', function (): void {
    aiKey('voyageai_key', 'sk-test');
    Http::fake();
    $call = app(EmbeddingCall::class);

    expect(fn () => $call->embed(['One'], $call->models()[0], 'meaning', inputType: 'classification'))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});
