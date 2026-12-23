<?php

declare(strict_types=1);

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Phases\Content\ChoosePostsStep;
use App\Domain\Import\Phases\ImportPhases;
use App\Domain\Import\Phases\Terms\TermsPhase;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Queries\ImportRuns;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Source\FileReader;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
});

it('skips the phases a left kind names, and still resumes a recorded skipped phase', function (): void {
    $skip = LeftBehind::of(['left' => ['comments', 'menus']])->phaseKeys();
    $phases = app(ImportPhases::class);

    $keys = [];

    for ($phase = $phases->first(ImportRunKind::Full, $skip); $phase !== null; $phase = $phases->after($phase->key(), ImportRunKind::Full, $skip)) {
        $keys[] = $phase->key();
    }

    expect($keys)->not->toContain('comments')
        ->and($keys)->not->toContain('comment-pages')
        ->and($keys)->not->toContain('menus')
        ->and($keys)->not->toContain('unplaced-menus')
        ->and($phases->resume('comments', ImportRunKind::Full, $skip)?->key())->toBe('redirects');
});

it('passes over a tag the person left behind, saying nothing (issue 656)', function (): void {
    $this->fake = importFake();
    $source = importSource($this->admin);
    $run = importRun($source, $this->admin, choices: [
        'owner' => (string) $this->admin->id,
        'roles' => [],
        'outside_images' => [],
        'media' => 'download',
        'left' => ['tags'],
        'left_counts' => ['tags' => 85],
        'drafts' => true,
    ]);
    $context = app(ImportRuns::class)->context($run, JobActor::of((string) $this->admin->id));

    $phase = app(TermsPhase::class);

    expect($phase->leftBehind(['id' => 9, 'taxonomy' => 'post_tag', 'name' => 'News', 'slug' => 'news', 'parent' => 0], $context))->toBeTrue()
        ->and($phase->leftBehind(['id' => 5, 'taxonomy' => 'category', 'name' => 'News', 'slug' => 'news', 'parent' => 0], $context))->toBeFalse()
        ->and(DB::table('import_map')->where('object_type', 'term')->where('object_id', '9')->exists())->toBeFalse()
        ->and(DB::table('import_messages')->where('code', 'term.left-behind')->exists())->toBeFalse();
});

it('reads nothing of the kinds a file import left behind', function (): void {
    Storage::fake('local');
    Queue::fake();
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $reader = new FileReader((string) $file->id, (string) $file->source_id, [
        'left' => ['people', 'comments', 'menus', 'tags'],
        'comments' => false,
        'drafts' => true,
    ]);

    expect($reader->page('users', [], 0, 10)->items)->toBe([])
        ->and($reader->page('comments', [], 0, 10)->items)->toBe([])
        ->and($reader->whole('menus')['menus'])->toBe([])
        ->and(array_column($reader->page('terms', [], 0, 500)->items, 'taxonomy'))->not->toContain('post_tag');
});

it('lists left kinds on the report, not as ready-blocking errors', function (): void {
    $this->fake = importFake();
    $source = importSource($this->admin);
    $run = ImportRun::query()->create([
        'source_id' => $source->id,
        'kind' => ImportRunKind::Full,
        'state' => ImportRunState::Finished,
        'phase' => 'check',
        'phase_token' => null,
        'options' => ['pause_ms' => 0],
        'choices' => [
            'owner' => (string) $this->admin->id,
            'roles' => [],
            'outside_images' => [],
            'media' => 'download',
            'left' => ['tags', 'menus'],
            'left_counts' => ['tags' => 85, 'menus' => 2],
            'drafts' => true,
        ],
        'started_by' => $this->admin->id,
        'started_at' => now(),
        'ended_at' => now(),
        'high_water_at' => now(),
    ]);

    $report = app(ImportScreen::class)->report((string) $run->id);

    expect($report['leftBehind'])->toBe([
        ['key' => 'tags', 'label' => 'Tags', 'count' => 85],
        ['key' => 'menus', 'label' => 'Menus', 'count' => 2],
    ])->and($report['problems'])->toBe(0);
});

it('keeps left kinds on a catch-up, and an old run without left brings everything', function (): void {
    $this->fake = importFake();
    $source = importSource($this->admin);
    ImportRun::query()->create([
        'source_id' => $source->id,
        'kind' => ImportRunKind::Full,
        'state' => ImportRunState::Finished,
        'phase' => 'check',
        'phase_token' => null,
        'options' => ['pause_ms' => 0],
        'choices' => [
            'owner' => (string) $this->admin->id,
            'roles' => [],
            'outside_images' => [],
            'media' => 'download',
            'left' => ['tags'],
            'left_counts' => ['tags' => 85],
            'drafts' => true,
        ],
        'started_by' => $this->admin->id,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subHour(),
        'high_water_at' => now()->subHour(),
    ]);

    $kept = app(ImportScreen::class)->catchUpWith((string) $source->id);
    $catchUp = importRun($source, $this->admin, ImportRunKind::CatchUp, $kept['choices'], $kept['options']);

    expect($catchUp->choices['left'] ?? null)->toBe(['tags'])
        ->and(LeftBehind::of([])->phaseKeys())->toBe([ChoosePostsStep::KEY])
        ->and(LeftBehind::of(['media' => 'download'])->phaseKeys())->toBe([ChoosePostsStep::KEY]);
});
