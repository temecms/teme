<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\AiVectors;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Ai\UsageLimits;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbedsTexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->fake = aiFake();

    // Vectors of the fake's three dimensions, one for each text.
    $this->vectors = fn (int $count, int $tokens = 10): AiVectors => new AiVectors(array_fill(0, $count, [0.1, 0.2, 0.3]), $tokens, 5);

    // What is recorded and spent now, so a refusal can be shown to add nothing.
    $this->counts = fn (): array => [AiActivity::query()->count(), (int) DB::table('ai_monthly_spend')->sum('requests')];
});

it('turns texts into vectors with exactly the model named, and records the request for nobody, without its texts (issue 948)', function (): void {
    $this->fake->vectors(($this->vectors)(2, 120));

    $made = app(EmbedsTexts::class)->embed(['Ferries to the islands', 'A secret harbour'], 'fake:fake-embed');
    $row = AiActivity::query()->sole();

    expect($made->vectors)->toBe([[0.1, 0.2, 0.3], [0.1, 0.2, 0.3]])
        ->and([$made->provider, $made->model, $made->dimensions, $made->inputTokens, $made->activityId])->toBe(['fake', 'fake-embed', 3, 120, $row->id])
        ->and($this->fake->embedded)->toBe([['Ferries to the islands', 'A secret harbour']])
        ->and($this->fake->requests)->toBe([])
        ->and($row->only(['task', 'user_id', 'plugin', 'subject_type', 'subject_id', 'outcome', 'provider', 'model', 'input_tokens', 'output_tokens']))->toEqual([
            'task' => 'meaning',
            'user_id' => null,
            'plugin' => null,
            'subject_type' => AiSubjectType::None,
            'subject_id' => null,
            'outcome' => AiOutcome::Answered,
            'provider' => 'fake',
            'model' => 'fake-embed',
            'input_tokens' => 120,
            'output_tokens' => 0,
        ])
        ->and((string) json_encode(DB::table('ai_activity')->get()))->not->toContain('Ferries')->not->toContain('harbour')
        ->and(app(AiSpend::class)->month()->requests)->toBe(1);
});

it('sends a batch a service takes fewer of at a time in several requests, recorded as one line (issue 948)', function (): void {
    $this->fake->mostTexts = 40;
    $this->fake->vectors(($this->vectors)(40, 400), ($this->vectors)(40, 400), ($this->vectors)(20, 200));
    $texts = array_map(fn (int $number): string => "Article {$number}", range(1, 100));

    $made = app(EmbedsTexts::class)->embed($texts, 'fake:fake-embed');

    expect(array_map(count(...), $this->fake->embedded))->toBe([40, 40, 20])
        ->and(count($made->vectors))->toBe(100)
        ->and($made->inputTokens)->toBe(1_000)
        ->and(AiActivity::query()->sole()->input_tokens)->toBe(1_000);
});

it('keeps the vectors already paid for when a later request fails, and sends only the rest next time (issue 948)', function (): void {
    $this->fake->mostTexts = 40;
    $first = new AiVectors(array_fill(0, 40, [1.0, 0.0, 0.0]), 400, 5);
    $this->fake->vectors($first, AiFailure::rateLimited(30));
    $texts = array_map(fn (int $number): string => "Article {$number}", range(1, 100));

    expect(fn () => app(EmbedsTexts::class)->embed($texts, 'fake:fake-embed'))->toThrow(EmbeddingsPaused::class);

    $this->fake->vectors(new AiVectors(array_fill(0, 40, [0.0, 1.0, 0.0]), 400, 5), new AiVectors(array_fill(0, 20, [0.0, 0.0, 1.0]), 200, 5));
    $made = app(EmbedsTexts::class)->embed($texts, 'fake:fake-embed');

    expect(array_map(count(...), $this->fake->embedded))->toBe([40, 40, 40, 20])
        ->and($this->fake->embedded[2][0])->toBe('Article 41')
        ->and([$made->vectors[0], $made->vectors[39], $made->vectors[40], $made->vectors[99]])->toBe([[1.0, 0.0, 0.0], [1.0, 0.0, 0.0], [0.0, 1.0, 0.0], [0.0, 0.0, 1.0]])
        ->and($made->inputTokens)->toBe(600)
        ->and(AiActivity::query()->orderBy('created_at')->orderBy('id')->pluck('input_tokens')->all())->toBe([400, 600]);

    // Used once: a third ask pays for all of it again.
    $this->fake->vectors(new AiVectors(array_fill(0, 40, [0.5, 0.5, 0.0]), 400, 5));
    app(EmbedsTexts::class)->embed(array_slice($texts, 0, 40), 'fake:fake-embed');

    expect($this->fake->embedded[4])->toHaveCount(40);
});

it('splits texts into requests by the service’s most tokens, a text over it alone (issue 948)', function (): void {
    $this->fake->mostTokens = 25;
    $ten = str_repeat('x', 30);
    $this->fake->vectors(($this->vectors)(2), ($this->vectors)(1), ($this->vectors)(2));

    app(EmbedsTexts::class)->embed([$ten, $ten, str_repeat('y', 300), $ten, $ten], 'fake:fake-embed');

    expect(array_map(count(...), $this->fake->embedded))->toBe([2, 1, 2]);
});

it('never asks another model when the one named fails: a failure is recorded and thrown (issue 948)', function (): void {
    aiTask('fixture');
    aiChoose('fixture', 'fake:fake-text', 'fake:fake-vision');
    $this->fake->vectors(AiFailure::invalidOutput(new AiUsage(input: 30)));

    expect(fn () => app(EmbedsTexts::class)->embed(['One'], 'fake:fake-embed'))->toThrow(AiFailure::class);

    expect($this->fake->embedded)->toHaveCount(1)
        ->and($this->fake->requests)->toBe([])
        ->and(AiActivity::query()->sole()->only(['outcome', 'error_type', 'input_tokens', 'user_id']))->toEqual([
            'outcome' => AiOutcome::Failed,
            'error_type' => AiFailureType::InvalidOutput,
            'input_tokens' => 30,
            'user_id' => null,
        ]);
});

it('tells the caller to pause when the service asks for fewer requests, recording what was sent (issue 948)', function (): void {
    $this->fake->vectors(AiFailure::rateLimited(20));

    try {
        app(EmbedsTexts::class)->embed(['One'], 'fake:fake-embed');
        $this->fail('The call didn’t pause.');
    } catch (EmbeddingsPaused $paused) {
        expect([$paused->reason, $paused->retryAfterSeconds])->toBe(['rate-limited', 20]);
    }

    expect(AiActivity::query()->sole()->error_type)->toBe(AiFailureType::RateLimited);
});

it('tells the caller to pause once the monthly budget is reached, sending and recording nothing (issue 948)', function (): void {
    cmSettings([UsageLimits::BUDGET => 1], AiSettings::KEY);
    DB::table('ai_monthly_spend')->insert(['month' => AiSpend::monthOf(now()), 'cost_microunits' => 1_000_000, 'requests' => 1, 'unpriced_requests' => 0]);
    $before = ($this->counts)();

    try {
        app(EmbedsTexts::class)->embed(['One'], 'fake:fake-embed');
        $this->fail('The call didn’t pause.');
    } catch (EmbeddingsPaused $paused) {
        expect([$paused->reason, $paused->retryAfterSeconds])->toBe(['budget', null]);
    }

    expect($this->fake->embedded)->toBe([])
        ->and(($this->counts)())->toBe($before);
});

it('never counts against a person’s hourly limit, which background work doesn’t have (issue 948)', function (): void {
    cmSettings([UsageLimits::HOURLY => 1], AiSettings::KEY);
    $this->fake->vectors(($this->vectors)(1), ($this->vectors)(1), ($this->vectors)(1));

    foreach (range(1, 3) as $time) {
        app(EmbedsTexts::class)->embed(['One'], 'fake:fake-embed');
    }

    expect(AiActivity::query()->whereNull('user_id')->count())->toBe(3);
});

it('refuses, sending and recording nothing, when AI is off or the model isn’t one it can use (issue 948)', function (Closure $arrange, string $model): void {
    $arrange();
    $this->fake->vectors(($this->vectors)(1));

    expect(fn () => app(EmbedsTexts::class)->embed(['One'], $model))->toThrow(AiFailure::class);

    expect($this->fake->embedded)->toBe([])
        ->and(($this->counts)())->toBe([0, 0]);
})->with([
    'AI off' => [fn () => config(['teme.ai.enabled' => false]), 'fake:fake-embed'],
    'the service not ready' => [fn () => aiFake()->ready = false, 'fake:fake-embed'],
    'a model that makes no embeddings' => [fn () => null, 'fake:fake-text'],
    'a model no service offers' => [fn () => null, 'fake:fake-gone'],
    'not a model at all' => [fn () => null, 'fake-embed'],
]);

it('refuses texts outside the bounds before anything is sent (issue 948)', function (array $texts): void {
    expect(fn () => app(EmbedsTexts::class)->embed($texts, 'fake:fake-embed'))->toThrow(InvalidArgumentException::class);

    expect($this->fake->embedded)->toBe([]);
})->with([
    'none' => [[]],
    'more than 100' => [array_fill(0, 101, 'Text')],
    'an empty one' => [['One', '  ']],
]);

it('refuses inside a database transaction, so a rollback can never hide what was spent (issue 948)', function (): void {
    $this->fake->vectors(($this->vectors)(1));

    expect(fn () => DB::transaction(fn () => app(EmbedsTexts::class)->embed(['One'], 'fake:fake-embed')))->toThrow(LogicException::class);

    expect($this->fake->embedded)->toBe([])
        ->and(($this->counts)())->toBe([0, 0]);
});

it('lists the embedding models of the ready services whose dimensions it knows (issue 948)', function (): void {
    expect(array_map(fn ($model): array => [$model->ref(), $model->dimensions], app(EmbedsTexts::class)->models()))->toBe([['fake:fake-embed', 3]]);

    aiFake()->ready = false;

    expect(app(EmbedsTexts::class)->models())->toBe([]);
});
