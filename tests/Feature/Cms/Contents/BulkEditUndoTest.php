<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\Input\StartBulkRunInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\Operations\StartBulkRun;
use App\Domain\Contents\Queries\UndoableRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Jobs\BulkRuns;

uses(RefreshDatabase::class);

// Draft takes scheduled items off the schedule, and an edit of many can be undone (issues 2044 and 2046).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create(['name' => 'Eve'])->assignRole('editor');
    $this->author = User::factory()->create(['name' => 'Ada'])->assignRole('author');
    $this->tomorrow = CarbonImmutable::now()->addDay()->startOfHour();
    $this->scheduled = function (string $title): Content {
        $item = lifecycleDraft($this->editor, $title);
        app(SchedulePublication::class)->execute(new SchedulePublicationInput($item->id, (string) $item->working_revision_id, 'publish', $this->tomorrow->toIso8601String(), (string) $this->editor->id));

        return $item->fresh();
    };
    $this->live = function (string $title): Content {
        $item = lifecycleDraft($this->editor, $title);
        app(PublishRevision::class)->execute(new PublishRevisionInput($item->id, (string) $item->working_revision_id, (string) $this->editor->id));

        return $item->fresh();
    };
    $this->undo = fn (array $items, array $was, ?User $person = null) => $this->actingAs($person ?? $this->editor)->postJson(route('content.bulk', ['type' => 'posts']), ['action' => 'undo', 'ids' => array_column($items, 'id'), 'was' => $was]);
    $this->pending = fn (Content $item): int => DB::table('scheduled_publications')->where('content_id', $item->id)->whereNull('cancelled_at')->whereNull('completed_at')->count();
});

it('takes scheduled items off the schedule, and puts them back with their times', function (): void {
    $items = [($this->scheduled)('One'), ($this->scheduled)('Two')];

    $answer = lscrBulkEdit($this->editor, $items, ['status' => 'draft'])->assertOk()->assertJsonPath('done', 2)->assertJsonPath('skipped', [])->assertJsonPath('changed.0.summary', 'taken off the schedule')->json();

    foreach ($items as $item) {
        expect($item->fresh())->status->toBe('draft')->scheduled_for->toBeNull()->and(($this->pending)($item))->toBe(0);
    }

    ($this->undo)($items, $answer['was'])->assertOk()->assertJsonPath('done', 2);

    foreach ($items as $item) {
        expect($item->fresh()->status)->toBe('scheduled')
            ->and($item->fresh()->scheduled_for->equalTo($this->tomorrow))->toBeTrue()
            ->and(($this->pending)($item))->toBe(1);
    }
});

it('says that a time has passed, and puts the rest back', function (): void {
    // Soon, so the person is still signed in once it has passed.
    $this->tomorrow = CarbonImmutable::now()->addMinutes(5);
    $item = ($this->scheduled)('Late');
    $answer = lscrBulkEdit($this->editor, [$item], ['status' => 'draft', 'author_id' => $this->author->id])->json();
    $this->travelTo($this->tomorrow->addMinute());

    ($this->undo)([$item], $answer['was'])->assertOk()->assertJsonPath('done', 0)->assertJsonPath('skipped.0.reason', 'Its time has passed, so it stays a draft.');
    expect($item->fresh())->status->toBe('draft')->author_id->toBe($this->editor->id);
});

it('puts back terms, the author, the discussion and the status, and what each item had besides', function (): void {
    $news = taxonomyTerm('category', 'News');
    $food = taxonomyTerm('category', 'Food');
    $draft = typesDraft($this->editor, 'post', 'With food', [$food->id]);
    $live = ($this->live)('Live');

    $answer = lscrBulkEdit($this->editor, [$draft, $live], ['add_terms' => [$news->id], 'remove_terms' => [$food->id], 'author_id' => $this->author->id, 'status' => 'published', 'discussion' => 'closed'])->assertOk()->assertJsonPath('done', 2)->json();
    expect($draft->fresh())->status->toBe('published')->author_id->toBe($this->author->id);

    ($this->undo)([$draft, $live], $answer['was'])->assertOk()->assertJsonPath('skipped', []);

    expect($draft->fresh())->status->toBe('draft')->author_id->toBe($this->editor->id)
        ->and($draft->fresh()->workingRevision->terms)->toBe([$food->id])
        ->and($draft->fresh()->comment_status->value)->toBe('open')
        // It was live before, so it stays live.
        ->and($live->fresh())->status->toBe('published')->author_id->toBe($this->editor->id)
        ->and($live->fresh()->workingRevision->terms)->toBe([]);
});

it('publishes again what the edit took down, never a change that waited', function (): void {
    $item = ($this->live)('Live');
    $was = lscrBulkEdit($this->editor, [$item], ['status' => 'draft'])->json('was');
    ($this->undo)([$item], $was)->assertJsonPath('skipped', []);

    expect($item->fresh())->status->toBe('published')->published_revision_id->toBe($item->published_revision_id);
});

it('leaves alone an item whose status changed since, and one the person may not change', function (): void {
    $item = ($this->scheduled)('One');
    $was = lscrBulkEdit($this->editor, [$item], ['status' => 'draft'])->json('was');

    ($this->undo)([$item], $was, $this->author)->assertJsonPath('done', 0)->assertJsonPath('skipped.0.reason', 'You may not change this item.');

    app(PublishRevision::class)->execute(new PublishRevisionInput($item->id, (string) $item->working_revision_id, (string) $this->editor->id));
    ($this->undo)([$item], $was)->assertJsonPath('done', 0)->assertJsonPath('skipped.0.reason', 'Someone changed this item meanwhile.');
    expect($item->fresh()->status)->toBe('published');
});

it('undoes an edit of every match, and only once', function (): void {
    $scheduled = array_map(fn (int $at): Content => ($this->scheduled)("Scheduled {$at}"), range(1, 30));
    BulkRuns::drafts($this->editor, 2);
    $run = app(StartBulkRun::class)->execute(new StartBulkRunInput('post', 'edit', ['tab' => 'scheduled'], (string) $this->editor->id, ['status' => 'draft']))['runId'];
    $count = fn (string $status): int => Content::query()->where('status', $status)->count();

    expect($count('scheduled'))->toBe(0)
        ->and(UndoableRun::latest((string) $this->editor->id, 'post'))->toBe(['id' => $run, 'action' => 'edit', 'count' => 30, 'skipped' => 0, 'refusal' => null]);

    $undo = fn (): array => app(StartBulkRun::class)->execute(new StartBulkRunInput('post', 'restore', [], (string) $this->editor->id, undoes: $run));
    expect($undo()['label'])->toBe('Put the posts just edited back as they were')
        ->and($count('scheduled'))->toBe(30)
        ->and($count('draft'))->toBe(2)
        ->and($scheduled[0]->fresh()->scheduled_for->equalTo($this->tomorrow))->toBeTrue()
        ->and(UndoableRun::latest((string) $this->editor->id, 'post'))->toBeNull()
        ->and($undo)->toThrow(Exception::class);
});
