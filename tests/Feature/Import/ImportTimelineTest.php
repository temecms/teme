<?php

declare(strict_types=1);

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\AdvanceImportRun;
use App\Domain\Import\Operations\FinishImportRun;
use App\Domain\Import\Operations\Input\AdvanceImportRunInput;
use App\Domain\Import\Operations\Input\FinishImportRunInput;
use App\Domain\Import\Operations\Input\RecordImportProgressInput;
use App\Domain\Import\Operations\Input\StartImportRunInput;
use App\Domain\Import\Operations\Input\StopImportRunInput;
use App\Domain\Import\Operations\RecordImportProgress;
use App\Domain\Import\Operations\StartImportRun;
use App\Domain\Import\Operations\StopImportRun;
use App\Domain\Import\Queries\ImportScreen;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fixtures\Import\CommentImports;
use Tests\Fixtures\Import\ImportRecords;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
});

/**
 * A run of a site that has started, with the fixture phases registered and its jobs not run.
 */
function itStarted(User $admin): ImportRun
{
    importFake();
    importPeople();
    $source = importSource($admin);
    Queue::fake();

    $result = scElevated(fn (): array => app(StartImportRun::class)->execute(new StartImportRunInput($source->id, ImportRunKind::Full, [], [], (string) $admin->id)));

    return ImportRun::query()->findOrFail($result['runId']);
}

it('records when each phase starts and ends, and when the run does', function (): void {
    CarbonImmutable::setTestNow('2027-12-20 10:00:00');
    $run = itStarted($this->admin);

    expect($run->phase_log)->toHaveCount(1)
        ->and($run->phase_log[0])->toMatchArray(['phase' => 'fixture-people', 'started_at' => '2027-12-20T10:00:00+00:00', 'ended_at' => null]);

    CarbonImmutable::setTestNow('2027-12-20 10:06:00');
    $next = strtolower((string) Str::ulid());
    app(AdvanceImportRun::class)->execute(new AdvanceImportRunInput($run->id, (string) $run->phase_token, 'fixture-notes', $next, (string) $this->admin->id));

    CarbonImmutable::setTestNow('2027-12-20 10:08:30');
    app(FinishImportRun::class)->execute(new FinishImportRunInput($run->id, $next, (string) $this->admin->id));

    $log = ImportRun::query()->findOrFail($run->id)->phase_log;

    expect($log)->toHaveCount(2)
        ->and($log[0])->toMatchArray(['phase' => 'fixture-people', 'started_at' => '2027-12-20T10:00:00+00:00', 'ended_at' => '2027-12-20T10:06:00+00:00'])
        ->and($log[1])->toMatchArray(['phase' => 'fixture-notes', 'started_at' => '2027-12-20T10:06:00+00:00', 'ended_at' => '2027-12-20T10:08:30+00:00']);
});

it('ends the open phase when a run is stopped', function (): void {
    CarbonImmutable::setTestNow('2027-12-20 10:00:00');
    $run = itStarted($this->admin);

    CarbonImmutable::setTestNow('2027-12-20 10:03:00');
    app(StopImportRun::class)->execute(new StopImportRunInput($run->id, (string) $this->admin->id));

    expect(ImportRun::query()->findOrFail($run->id)->phase_log[0]['ended_at'])->toBe('2027-12-20T10:03:00+00:00');
});

it('records how far the running phase has got, for the attempt that runs it alone', function (): void {
    $run = itStarted($this->admin);
    $token = (string) $run->phase_token;
    $record = fn (string $with, string $phase = 'fixture-people'): bool => app(RecordImportProgress::class)
        ->execute(new RecordImportProgressInput($run->id, $with, $phase, 1250, 24172, (string) $this->admin->id));

    expect($record($token))->toBeTrue()
        ->and(ImportRun::query()->findOrFail($run->id)->phase_log[0])->toMatchArray(['done' => 1250, 'total' => 24172])
        ->and(app(RecordImportProgress::class)->execute(new RecordImportProgressInput($run->id, $token, 'fixture-people', 1300, 24172, (string) $this->admin->id)))->toBeTrue()
        ->and($record('stale'))->toBeFalse()
        ->and($record($token, 'fixture-notes'))->toBeFalse()
        ->and(ImportRun::query()->findOrFail($run->id)->phase_log[0]['done'])->toBe(1300);
});

it('writes no progress for anyone who may not import', function (): void {
    $run = itStarted($this->admin);
    $before = DB::table('import_runs')->orderBy('id')->get()->toJson();

    $act = fn () => app(RecordImportProgress::class)->execute(new RecordImportProgressInput($run->id, (string) $run->phase_token, 'fixture-people', 5, 10, (string) $this->editor->id));

    expect($act)->toThrow(AuthorizationException::class)
        ->and(DB::table('import_runs')->orderBy('id')->get()->toJson())->toBe($before);
});

it('draws the timeline: a block for each run, durations, the running step open, and the time left once it can be worked out', function (): void {
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    $articles = ImportRecords::run($source, [
        'choices' => '{"media": "later"}',
        'started_at' => now()->subHours(3),
        'ended_at' => now()->subMinutes(25),
        'phase_log' => json_encode([
            ['phase' => 'content', 'started_at' => now()->subHours(3)->toIso8601String(), 'ended_at' => now()->subHours(3)->addMinutes(6)->toIso8601String(), 'done' => 4, 'total' => 4],
        ]),
    ]);
    $started = CarbonImmutable::now()->subMinutes(13);
    $pass = ImportRecords::run($source, [
        'kind' => 'media',
        'state' => 'running',
        'phase' => 'media',
        'phase_token' => strtolower((string) Str::ulid()),
        'choices' => '{"media": "later"}',
        'follows_run_id' => $articles,
        'started_at' => $started,
        'ended_at' => null,
        'phase_log' => json_encode([
            ['phase' => 'media', 'started_at' => $started->toIso8601String(), 'ended_at' => null, 'done' => 1250, 'total' => 24172, 'marks' => [[$started->addMinutes(3)->getTimestamp(), 250], [$started->addMinutes(8)->getTimestamp(), 750], [$started->addMinutes(12)->getTimestamp(), 1150]]],
        ]),
    ]);

    $timeline = app(ImportScreen::class)->timeline($articles);

    expect(array_column($timeline['blocks'], 'id'))->toBe([$pass, $articles])
        ->and(array_column($timeline['blocks'], 'title'))->toBe(['Pictures', 'Articles'])
        ->and(collect($timeline['blocks'][1]['steps'])->firstWhere('key', 'content'))->toMatchArray(['state' => 'done', 'seconds' => 360])
        ->and($timeline['blocks'][0]['state'])->toBe('running')
        ->and(collect($timeline['blocks'][0]['steps'])->firstWhere('key', 'media'))->toMatchArray(['state' => 'now', 'done' => 1250, 'total' => 24172, 'estimating' => false])
        ->and(collect($timeline['blocks'][0]['steps'])->firstWhere('key', 'media')['secondsLeft'])->toBeGreaterThan(0)
        ->and($timeline['figures']['left'])->toMatchArray(['state' => 'time'])
        ->and(array_column($timeline['whole']['runs'], 'label'))->toBe(['Pictures run', 'Articles run'])
        ->and($timeline['whole']['everything'])->toEndWith("/runs/{$articles}/whole");

    // Two minutes in, or under one percent done: working it out.
    DB::table('import_runs')->where('id', $pass)->update(['phase_log' => json_encode([
        ['phase' => 'media', 'started_at' => now()->subSeconds(90)->toIso8601String(), 'ended_at' => null, 'done' => 900, 'total' => 24172, 'marks' => []],
    ])]);
    $young = app(ImportScreen::class)->timeline($pass);

    expect(collect($young['blocks'][0]['steps'])->firstWhere('key', 'media'))->toMatchArray(['secondsLeft' => null, 'estimating' => true])
        ->and($young['figures']['left'])->toBe(['state' => 'working-out', 'seconds' => null]);
});

it('downloads the whole import: both runs\' rows, each object once with the latest outcome and the run it came from', function (): void {
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    $articles = ImportRecords::run($source, ['choices' => '{"media": "later"}', 'started_at' => now()->subHours(3), 'ended_at' => now()->subHours(2)]);
    $pass = ImportRecords::run($source, ['kind' => 'media', 'follows_run_id' => $articles, 'choices' => '{"media": "later"}', 'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(10)]);
    ImportRecords::entry($source, $articles, 'post', '20', 'created');
    ImportRecords::entry($source, $articles, 'attachment', '10', 'failed');
    // The pass touched attachment 10 after the articles' run: the map holds its outcome now, in the pass's name.
    DB::table('import_map')->where('object_type', 'attachment')->update(['run_id' => $pass, 'outcome' => 'created', 'status' => 'imported', 'teme_type' => 'media', 'teme_id' => 'm1']);
    ImportRecords::entry($source, $pass, 'attachment', '11', 'failed');
    ImportRecords::message($pass, null, 'attachment.download-failed', 'A run message.', 'error');

    $body = $this->actingAs($this->admin)->get("/admin/tools/import/runs/{$articles}/whole")->assertOk()->streamedContent();
    $lines = array_values(array_filter(explode("\n", ltrim($body, "\xEF\xBB\xBF"))));

    expect($lines[0])->toBe('type,wordpress_id,outcome,teme_type,teme_id,messages,run')
        ->and($lines)->toContain('post,20,created,content,'.DB::table('import_map')->where('object_id', '20')->value('teme_id').',,Articles run')
        ->and($lines)->toContain('attachment,10,created,media,m1,,Pictures run')
        ->and(collect($lines)->filter(fn (string $line): bool => str_starts_with($line, 'attachment,10,'))->count())->toBe(1)
        ->and($lines)->toContain('run,,,,,A run message.,Pictures run');

    $attention = $this->actingAs($this->admin)->get("/admin/tools/import/runs/{$articles}/whole-attention")->assertOk()->streamedContent();

    expect($attention)->toContain('attachment,11,failed')->not->toContain('post,20,');
});

it('adds the one-address note when most comments with an address share a private one', function (int $same, int $others, bool $noted): void {
    cmSettings(['keep_ip_days' => 30]);
    $companion = importFake();
    $source = importSource();
    $item = cmItem($this->admin);
    CommentImports::post($source, 20, $item, '/harbour-news/');
    $today = now()->utc()->format('Y-m-d H:i:s');
    $comments = [];

    foreach (range(1, $same + $others) as $id) {
        $comments[] = CommentImports::item($id, ['date_gmt' => $today, 'author_ip' => $id <= $same ? '10.0.0.5' : '93.184.217.'.$id]);
    }

    $run = CommentImports::run($companion, $source, $comments);
    $note = ImportMessageRecord::query()->where('run_id', $run->id)->where('code', 'comments.one-address')->first();

    expect($note !== null)->toBe($noted);

    if ($noted) {
        expect($note->message)->toBe("WordPress recorded its proxy’s address, not visitors’ addresses, for {$same} comments; their real addresses weren’t kept.")
            ->and($note->level->value)->toBe('warning')
            ->and($run->state)->toBe(ImportRunState::Finished);
    }
})->with([
    'exactly 20 of 20' => [20, 0, true],
    '80% of 25' => [20, 5, true],
    'below 80% of 25' => [19, 6, false],
    'fewer than 20 comments' => [19, 0, false],
]);

it('adds no note when the shared address is a public one', function (): void {
    cmSettings(['keep_ip_days' => 30]);
    $companion = importFake();
    $source = importSource();
    CommentImports::post($source, 20, cmItem($this->admin), '/harbour-news/');
    $today = now()->utc()->format('Y-m-d H:i:s');
    $comments = array_map(fn (int $id): array => CommentImports::item($id, ['date_gmt' => $today, 'author_ip' => '93.184.216.34']), range(1, 25));

    $run = CommentImports::run($companion, $source, $comments);

    expect(ImportMessageRecord::query()->where('run_id', $run->id)->where('code', 'comments.one-address')->exists())->toBeFalse();
});

it('has a list phase tell the phase log how many objects it has brought, once in five seconds', function (): void {
    $companion = importFake();
    $source = importSource();
    CommentImports::post($source, 20, cmItem($this->admin), '/harbour-news/');
    $comments = array_map(fn (int $id): array => CommentImports::item($id), range(1, 7));

    $run = CommentImports::run($companion, $source, $comments);
    $entry = collect($run->fresh()->phase_log)->firstWhere('phase', 'comments');

    expect($entry)->not->toBeNull()
        ->and($entry['done'])->toBe(7)
        ->and($entry['ended_at'])->not->toBeNull();
});
