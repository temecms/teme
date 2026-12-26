<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Backups\Jobs\BringSiteJob;
use App\Domain\Backups\Models\BackupDestination;
use App\Domain\Backups\Restore\RestoreSite;
use App\Domain\Backups\SiteMoves;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Users\Queries\FirstRun;
use App\Models\User;
use Illuminate\Foundation\MaintenanceModeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Backups\NewServer;
use Tests\Fixtures\Backups\RunnableBackups;
use Tests\Fixtures\Backups\ScratchSite;

uses(RefreshDatabase::class);

// The move from the setup page, carried out by its job on the long-jobs
// worker, onto a server that knows nothing (issue 1224).

beforeEach(function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    [$this->old, $this->new, $this->backups] = [null, null, null];
    // A disk of this test's own: a move record in the shared storage folder would hold every parallel worker's public pages.
    Storage::fake('local');
});

afterEach(function (): void {
    $this->backups?->delete();
    $this->new?->close();
    $this->old?->close();
});

/**
 * An old site with an administrator and one backup, then a new server; returns the move's id, the run and the recovery key.
 *
 * @return array{id: string, run: string, key: string}
 */
function bsjMoveReady(mixed $test, bool $copy, ?string $typedKey = null): array
{
    NewServer::useAppKey('base64:'.base64_encode(str_repeat('o', 32)));
    $test->old = ScratchSite::open();
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'database']);
    app()->forgetInstance(MaintenanceModeManager::class);
    $test->backups = RunnableBackups::atFolders(1);
    User::factory()->create(['name' => 'Ada Okafor', 'email' => 'ada@example.org'])->assignRole('administrator');
    $recovery = NewServer::recoveryKey($test->backups);
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

    // The new server: another key, a database that knows nothing.
    $test->new = NewServer::open('base64:'.base64_encode(str_repeat('n', 32)));
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'database']);
    app()->forgetInstance(MaintenanceModeManager::class);

    $moves = app(SiteMoves::class);
    $token = $moves->open();
    $id = (string) $moves->authorizedId($token);
    $moves->saveDiscovery($id, ['kind' => 'folder', 'path' => $test->backups->repositories[0]->folder, 'recovery_key' => $typedKey ?? $recovery->value()], [
        ['id' => $backup->runId, 'problems' => []],
    ]);
    $moves->queue($id, $backup->runId, $copy);

    return ['id' => $id, 'run' => $backup->runId, 'key' => $recovery->value()];
}

/** Every row of every table in the database, as text. */
function bsjEveryRow(): string
{
    $tables = array_map(fn (object $row): string => $row->tablename, DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'"));

    return implode("\n", array_map(fn (string $table): string => (string) DB::selectOne("SELECT string_agg(t::text, ' ') AS rows FROM \"{$table}\" t")->rows, $tables));
}

it('brings a site here as a copy: its people come across, it is marked a copy before it opens, and the old site’s places are removed', function (): void {
    ['id' => $id, 'key' => $key] = bsjMoveReady($this, copy: true);

    (new BringSiteJob($id))->handle(app(RestoreSite::class), app(SiteMoves::class), app(FirstRun::class));

    $record = app(SiteMoves::class)->read($id);

    expect($record['state'])->toBeIn(['done', 'installing'], (string) ($record['message'] ?? ''))
        ->and(User::query()->where('email', 'ada@example.org')->exists())->toBeTrue()
        ->and(SiteCopy::active())->toBeTrue()
        ->and(BackupDestination::query()->where('state', '!=', 'removed')->count())->toBe(0)
        ->and(app()->isDownForMaintenance())->toBeFalse()
        // The keys were used for the move only.
        ->and(Storage::disk('local')->exists("moves/{$id}.secrets"))->toBeFalse();

    $logs = collect(File::glob(storage_path('logs/*.log')))->map(fn (string $file): string => (string) file_get_contents($file))->implode("\n");
    $moveFiles = collect(Storage::disk('local')->allFiles('moves'))->map(fn (string $file): string => (string) Storage::disk('local')->get($file))->implode("\n");

    expect(bsjEveryRow())->not->toContain($key)
        ->and($logs)->not->toContain($key)
        ->and($moveFiles)->not->toContain($key);
});

it('brings a site here as the real site: it is not a copy, and the old site’s places carry on', function (): void {
    ['id' => $id] = bsjMoveReady($this, copy: false);

    (new BringSiteJob($id))->handle(app(RestoreSite::class), app(SiteMoves::class), app(FirstRun::class));

    expect(app(SiteMoves::class)->read($id)['state'])->toBeIn(['done', 'installing'])
        ->and(SiteCopy::active())->toBeFalse()
        ->and(BackupDestination::query()->whereNull('paused_at')->where('state', '!=', 'removed')->count())->toBe(1);
});

it('says why, and keeps no key, when the recovery key doesn’t open the backup', function (): void {
    ['id' => $id] = bsjMoveReady($this, copy: true, typedKey: 'not-the-key');
    $moves = app(SiteMoves::class);

    (new BringSiteJob($id))->handle(app(RestoreSite::class), $moves, app(FirstRun::class));

    expect($moves->read($id)['state'])->toBe('failed')
        ->and($moves->read($id)['message'])->not->toBe('')
        ->and(Storage::disk('local')->exists("moves/{$id}.secrets"))->toBeFalse()
        ->and(User::query()->count())->toBe(0);
});

it('writes in the log why a move stopped (issue 1571)', function (): void {
    ['id' => $id] = bsjMoveReady($this, copy: true);
    Exceptions::fake();
    // A place without its folder's path is an error nothing in the move expects.
    $moves = app(SiteMoves::class);
    $run = $moves->read($id)['backup'];
    $moves->finish($id, false, null, null);
    $moves->saveDiscovery($id, ['kind' => 'folder', 'recovery_key' => 'x'], [['id' => $run, 'problems' => []]]);
    $moves->queue($id, $run, true);

    (new BringSiteJob($id))->handle(app(RestoreSite::class), $moves, app(FirstRun::class));

    expect(app(SiteMoves::class)->read($id)['state'])->toBe('failed');
    Exceptions::assertReported(fn (ErrorException $error): bool => str_contains($error->getMessage(), 'path'));
});
