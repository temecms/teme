<?php

declare(strict_types=1);

use App\Domain\Ai\AiSubject;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\Asking\AiSuggestions;
use App\Domain\Ai\Asking\Jobs\AnswerAiRequest;
use App\Domain\Contents\Models\Content;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('author');
    $this->item = aiDraft($this->author, 'The ferry is late.', 'Fares rise on Monday.');
    $this->fake = aiReady();
});

it('answers an AI request the update meets, asking the model once', function (string $way): void {
    $this->fake->answer(aiText('Fares rise Monday.'));
    $drill = UpdateDrill::onTheQueue();
    $id = strtolower((string) Str::ulid());
    $options = ['from' => 0, 'to' => 21];
    $subject = new AiSubject(AiSubjectType::Content, $this->item->id, $this->item->working_revision_id, '1', $options);

    app(AiSuggestions::class)->start($id, (string) $this->author->id, 'fixture', $subject, ['Fake AI']);
    AnswerAiRequest::dispatch($id, 'fixture', 'content', $subject->id, $subject->revisionId, '1', $options, (string) $this->author->id);

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [AnswerAiRequest::class]))->toBe([]);

    expect($this->fake->requests)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0);

    // Every request the update met keeps its answer, paid for once (issue 911).
    expect(app(AiSuggestions::class)->find($id)?->forPage())->toBe(['state' => 'ready', 'values' => ['text' => 'Fares rise Monday.'], 'sentTo' => ['Fake AI']])
        ->and(DB::table('ai_activity')->where('id', $id)->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

/**
 * Starts the request as the editor does and queues its job. Returns its ID.
 */
function surviveAsk(User $author, Content $item): string
{
    $id = strtolower((string) Str::ulid());
    $options = ['from' => 0, 'to' => 21];
    $subject = new AiSubject(AiSubjectType::Content, $item->id, $item->working_revision_id, '1', $options);

    app(AiSuggestions::class)->start($id, (string) $author->id, 'fixture', $subject, ['Fake AI']);
    AnswerAiRequest::dispatch($id, 'fixture', 'content', $subject->id, $subject->revisionId, '1', $options, (string) $author->id);

    return $id;
}

it('keeps an AI answer, or asks once more, when the update cut the request off or handed it out again', function (string $way): void {
    $this->fake->answer(aiText('Fares rise Monday.'));
    $drill = UpdateDrill::onTheQueue();

    $id = surviveAsk($this->author, $this->item);

    expect($drill->run($way))->toBeTrue();

    // The answer came back once, was paid for once, and the page finds it.
    expect($this->fake->requests)->toHaveCount(1)
        ->and(app(AiSuggestions::class)->find($id)?->state)->toBe('ready')
        ->and(DB::table('ai_activity')->where('id', $id)->pluck('outcome')->all())->toBe(['suggested'])
        ->and((int) DB::table('ai_monthly_spend')->sum('requests'))->toBe(1)
        ->and((int) DB::table('ai_monthly_spend')->sum('cost_microunits'))->toBe(1100)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([UpdateDrill::CUT_OFF => [UpdateDrill::CUT_OFF], UpdateDrill::HANDED_OUT_AGAIN => [UpdateDrill::HANDED_OUT_AGAIN]]);

it('asks once more, counts the lost answer’s spend, and does not mark the request failed, when the answer could not be kept', function (): void {
    $this->fake->answer(aiText('Fares rise Monday.'));
    $this->fake->answer(aiText('Fares rise Monday.'));
    $store = new class(new ArrayStore) extends CacheRepository
    {
        public bool $refused = false;

        public function put($key, $value, $ttl = null): bool
        {
            if (! $this->refused && str_ends_with((string) $key, '.kept')) {
                $this->refused = true;

                throw new RuntimeException('The cache is away.');
            }

            return parent::put($key, $value, $ttl);
        }
    };
    app()->instance(AiSuggestions::class, new AiSuggestions($store));
    $drill = UpdateDrill::onTheQueue();

    $id = surviveAsk($this->author, $this->item);
    $drill->work();

    expect($store->refused)->toBeTrue()
        ->and($this->fake->requests)->toHaveCount(2)
        ->and(app(AiSuggestions::class)->find($id)?->state)->toBe('ready')
        ->and(DB::table('ai_activity')->where('id', $id)->pluck('outcome')->all())->toBe(['suggested'])
        // The first answer was paid for though it was lost: the budget counts both calls.
        ->and(DB::table('ai_activity')->where('id', '<>', $id)->pluck('outcome')->all())->toBe(['discarded'])
        ->and((int) DB::table('ai_monthly_spend')->sum('requests'))->toBe(2)
        ->and((int) DB::table('ai_monthly_spend')->sum('cost_microunits'))->toBe(2200)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
});
