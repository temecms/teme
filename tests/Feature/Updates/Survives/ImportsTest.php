<?php

declare(strict_types=1);

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Input\StartImportRunInput;
use App\Domain\Import\Operations\StartImportRun;
use App\Domain\Import\Queries\ImportScreen;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Fixtures\Import\AcceptanceSite;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    Storage::fake('media');
    Storage::fake('media-originals');
    Sleep::fake();
    $this->site = AcceptanceSite::serve();
    $this->source = importSource();
});

/**
 * How many rows each table the import fills holds.
 *
 * @return array<string, int>
 */
function surviveImportRows(): array
{
    $rows = [];

    foreach (['users', 'terms', 'media', 'contents', 'comments', 'navigations'] as $table) {
        $rows[$table] = DB::table($table)->count();
    }

    return $rows;
}

it('finishes an import the update meets part way, with every object of the old site once and its report right', function (string $way, int $jobs): void {
    $before = surviveImportRows();
    $drill = UpdateDrill::onTheQueue();

    /** @var array{runId: string} $started */
    $started = scElevated(fn (): array => app(StartImportRun::class)->execute(new StartImportRunInput($this->source->id, ImportRunKind::Full, ['pause_ms' => 0], $this->site->choices())));

    expect($drill->run($way, $jobs))->toBeTrue();

    $run = ImportRun::query()->findOrFail($started['runId']);
    $outcomes = [];

    foreach (array_slice(iterator_to_array(app(ImportScreen::class)->lines($run->id, false), false), 1) as $line) {
        [$type, $id, $outcome] = str_getcsv(trim($line));

        if (in_array($type, ['user', 'term', 'attachment', 'post', 'comment', 'menu', 'redirect'], true)) {
            $outcomes["{$type}:{$id}"] = $outcome;
        }
    }

    $added = array_map(fn (int $after, int $was): int => $after - $was, surviveImportRows(), $before);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($outcomes)->toEqualCanonicalizing($this->site->outcomes())
        ->and(array_combine(array_keys($before), $added))->toBe(['users' => 3, 'terms' => 5, 'media' => 2, 'contents' => 7, 'comments' => 5, 'navigations' => 1])
        ->and(DB::table('tracked_jobs')->where('run_id', $run->id)->pluck('state')->all())->toBe(['finished'])
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways())->with([
    'early in the run' => 3,
    'late in the run' => 20,
]);
