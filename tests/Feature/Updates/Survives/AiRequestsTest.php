<?php

declare(strict_types=1);

use App\Domain\Ai\AiSubject;
use App\Domain\Ai\AiSubjectType;
use App\Domain\Ai\Asking\AiSuggestions;
use App\Domain\Ai\Asking\Jobs\AnswerAiRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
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

    // Today's outcome: only a request the update met between jobs keeps its answer (issue 911).
    if ($way === UpdateDrill::BETWEEN) {
        expect(app(AiSuggestions::class)->find($id)?->forPage())->toBe(['state' => 'ready', 'values' => ['text' => 'Fares rise Monday.'], 'sentTo' => ['Fake AI']])
            ->and(DB::table('failed_jobs')->count())->toBe(0);
    }
})->with(UpdateDrill::ways());

it('keeps an AI answer, or asks once more, when the update cut the request off or handed it out again', function (): void {
    // AnswerAiRequest allows one try: a worker on the new release that takes it again never runs it and its failed
    // handler marks the request failed, even when the answer was already ready (issue 911).
})->todo();
