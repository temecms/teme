<?php

declare(strict_types=1);

use App\Domain\Backups\BackupRunKind;
use App\Domain\Backups\BackupRunState;
use App\Domain\Backups\Models\BackupRun;
use App\Domain\Backups\Restore\MaintenanceWindow;
use App\Domain\Backups\Restore\RestoreRefused;
use App\Domain\Backups\Restore\RestoreRequest;
use App\Domain\Backups\Restore\RestoreSite;
use App\Domain\Backups\Restore\RestoreStage;
use App\Domain\Deployment\DeployLock;
use App\Domain\Media\MediaDisks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Backups\BackupRecords;
use Tests\Fixtures\Backups\TemporaryRepository;
use Tests\Fixtures\Deployment\DeployLockSession;

require_once __DIR__.'/restore-support.php';

uses(RefreshDatabase::class);

beforeEach(fn () => restoreSiteSetUp($this));

afterEach(fn () => restoreSiteTearDown($this));

it('leaves the site as it was, and open, when pg_restore fails with nothing removed', function (): void {
    ($this->backedUp)();
    ($this->changeIt)();
    Process::fake(['*--single-transaction*' => Process::result(errorOutput: "pg_restore: error: out of disk space\n", exitCode: 1)]);

    $result = app(RestoreSite::class)->run(new RestoreRequest);

    expect($result->succeeded)->toBeFalse()
        ->and($result->stage)->toBe(RestoreStage::SiteUntouched)
        ->and($result->sentence)->toBe('pg_restore couldn’t restore the database. The log has its own words. Nothing was changed: the site is as it was.')
        ->and($result->siteOpen)->toBeTrue()
        ->and(DB::table('users')->value('name'))->toBe('After the backup')
        ->and(app()->maintenanceMode()->active())->toBeFalse();
});

it('keeps the site closed, naming the safety backup, when pg_restore fails after the newer tables went', function (): void {
    ($this->backedUp)();
    DB::statement('CREATE TABLE newer_things (id bigint PRIMARY KEY)');
    Process::fake(['*--single-transaction*' => Process::result(errorOutput: "pg_restore: error: out of disk space\n", exitCode: 1)]);

    $result = app(RestoreSite::class)->run(new RestoreRequest);

    expect($result->stage)->toBe(RestoreStage::TablesDropped)
        ->and($result->sentence)->toBe("pg_restore couldn’t restore the database. The log has its own words. The database wasn’t restored, but 1 table newer than the backup was removed first, so the site stays closed. Restore the safety backup to put it back: php artisan teme:backup:restore {$result->safetyRunId}.")
        ->and($result->siteOpen)->toBeFalse()
        ->and(Schema::hasTable('newer_things'))->toBeFalse()
        ->and(app()->maintenanceMode()->active())->toBeTrue();
});

it('refuses while teme:deploy holds the deploy lock, before anything is written', function (): void {
    ($this->backedUp)();
    ($this->changeIt)();
    $runs = DB::table('backup_runs')->count();
    DeployLockSession::hold();

    expect(fn () => app(RestoreSite::class)->run(new RestoreRequest))->toThrow(RestoreRefused::class, RestoreSite::DEPLOY_RUNNING)
        // No restore run, no safety backup, no event: the site as it was, and open.
        ->and(DB::table('backup_runs')->count())->toBe($runs)
        ->and(BackupRun::query()->where('kind', BackupRunKind::Restore->value)->exists())->toBeFalse()
        ->and(DB::table('security_events')->where('type', 'backup.restore_started')->exists())->toBeFalse()
        ->and(app()->maintenanceMode()->active())->toBeFalse()
        ->and(DB::table('users')->pluck('name')->all())->toBe(['After the backup'])
        ->and(MediaDisks::originals()->get("{$this->image}/1/original.jpg"))->toBe('changed after the backup');
});

it('refuses, naming the restore, while another restore holds the deploy lock', function (): void {
    ($this->backedUp)();
    $runs = DB::table('backup_runs')->count();
    DeployLockSession::hold(DeployLock::RESTORE);

    expect(fn () => app(RestoreSite::class)->run(new RestoreRequest))->toThrow(RestoreRefused::class, RestoreSite::RESTORE_RUNNING)
        ->and(DB::table('backup_runs')->count())->toBe($runs);
});

it('stops before pg_restore when the deploy lock is lost, the database unchanged', function (): void {
    ($this->backedUp)();
    ($this->changeIt)();

    $result = app(RestoreSite::class)->run(new RestoreRequest(withoutSafetyBackup: true), function (string $step): void {
        if ($step === 'Clearing the page cache.') {
            // The restore's own lock session ends, as a killed backend's does; the backup lock's stays.
            $pid = DB::connection(DeployLock::CONNECTION)->scalar('SELECT pg_backend_pid()');
            DB::select('SELECT pg_terminate_backend(?)', [$pid]);
        }
    });

    expect($result->succeeded)->toBeFalse()
        ->and($result->stage)->toBe(RestoreStage::SiteUntouched)
        ->and($result->sentence)->toContain(RestoreSite::DEPLOY_LOCK_LOST_BEFORE_DATABASE)
        ->and($result->siteOpen)->toBeTrue()
        ->and(app()->maintenanceMode()->active())->toBeFalse()
        ->and(DB::table('users')->pluck('name')->all())->toBe(['After the backup']);
});

it('stops before dropping the tables the backup lacks when the deploy lock is lost, the site open again', function (): void {
    ($this->backedUp)();
    DB::statement('CREATE TABLE newer_things (id bigint PRIMARY KEY)');

    $result = app(RestoreSite::class)->run(new RestoreRequest(withoutSafetyBackup: true), function (string $step): void {
        if ($step === 'Clearing the page cache.') {
            $pid = DB::connection(DeployLock::CONNECTION)->scalar('SELECT pg_backend_pid()');
            DB::select('SELECT pg_terminate_backend(?)', [$pid]);
        }
    });

    expect($result->succeeded)->toBeFalse()
        ->and($result->stage)->toBe(RestoreStage::SiteUntouched)
        ->and($result->sentence)->toContain(RestoreSite::DEPLOY_LOCK_LOST_BEFORE_DATABASE)
        ->and($result->siteOpen)->toBeTrue()
        ->and(app()->maintenanceMode()->active())->toBeFalse()
        ->and(Schema::hasTable('newer_things'))->toBeTrue();
});

it('holds the deploy lock from the safety backup through the database, and lets go when it ends', function (): void {
    ($this->backedUp)();
    ($this->changeIt)();
    $taken = [];

    $result = app(RestoreSite::class)->run(new RestoreRequest, function (string $step) use (&$taken): void {
        if (in_array($step, ['Making a safety backup of the site as it is now.', 'Restoring the database.'], true)) {
            try {
                DeployLockSession::hold();
                $taken[$step] = 'by a deploy';
                DeployLockSession::close();
            } catch (RuntimeException) {
                $taken[$step] = 'by the restore';
            }
        }
    });

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and($taken)->toBe(['Making a safety backup of the site as it is now.' => 'by the restore', 'Restoring the database.' => 'by the restore']);

    DeployLockSession::hold();
});

it('keeps the site closed when it stops after the database, and finishes when run again, without a second safety backup', function (): void {
    $runId = ($this->backedUp)();
    ($this->changeIt)();

    $stopped = app(RestoreSite::class)->run(new RestoreRequest, function (string $step): void {
        if (str_starts_with($step, 'Restoring 3 media files')) {
            throw new RuntimeException('The disk went away.');
        }
    });
    $safety = $stopped->safetyRunId;

    expect($stopped->succeeded)->toBeFalse()
        ->and($stopped->stage)->toBe(RestoreStage::DatabaseRestored)
        ->and($stopped->sentence)->toBe("The restore stopped on an error Teme didn’t expect. The log has its details. The database is restored but the restore didn’t finish, so the site stays closed. Run php artisan teme:backup:restore {$runId} again to finish it, or php artisan teme:backup:restore {$safety} to go back to the site as it was.")
        ->and($stopped->siteOpen)->toBeFalse()
        ->and(app()->maintenanceMode()->active())->toBeTrue()
        ->and(MaintenanceWindow::unfinished())->toMatchArray(['run' => $runId, 'safety' => $safety])
        ->and(BackupRun::query()->where('kind', BackupRunKind::Restore->value)->sole()->state)->toBe(BackupRunState::Failed)
        ->and(DB::table('users')->value('name'))->toBe('Before the backup');

    $finished = app(RestoreSite::class)->run(new RestoreRequest(runId: $runId));

    expect($finished->succeeded)->toBeTrue($finished->sentence)
        ->and($finished->safetyRunId)->toBe($safety)
        ->and($finished->notes[0])->toStartWith("A restore of {$runId} didn’t finish, and the site has been closed since ")
        ->and($this->backups->runsAt(0))->toHaveCount(2)
        ->and(MediaDisks::originals()->get("{$this->image}/1/original.jpg"))->toBe("original of {$this->image}")
        ->and(app()->maintenanceMode()->active())->toBeFalse();
});

it('goes back to the safety backup at a place the restored database doesn’t know, holding what was edited during the download', function (): void {
    $runId = ($this->backedUp)();
    // A place added after the backup, tried first, so the safety backup lands there.
    $this->later = TemporaryRepository::make();
    BackupRecords::key(BackupRecords::destination(['name' => 'Added later', 'location' => ['path' => $this->later->folder], 'repository_id' => $this->later->id, 'created_at' => now()->subDay()]));

    $stopped = app(RestoreSite::class)->run(new RestoreRequest(place: 'Place 1', runId: $runId), function (string $step): void {
        if (str_starts_with($step, 'Fetching the copy')) {
            DB::table('users')->update(['name' => 'Edited during the download']);
        }

        if (str_starts_with($step, 'Restoring 3 media files')) {
            throw new RuntimeException('The disk went away.');
        }
    });

    expect($stopped->stage)->toBe(RestoreStage::DatabaseRestored)
        ->and(MaintenanceWindow::unfinished()['safety_place'])->toMatchArray(['name' => 'Added later', 'kind' => 'folder', 'repository_id' => $this->later->id])
        ->and(DB::table('backup_destinations')->where('name', 'Added later')->exists())->toBeFalse();

    $back = app(RestoreSite::class)->run(new RestoreRequest(runId: $stopped->safetyRunId));

    expect($back->succeeded)->toBeTrue($back->sentence)
        ->and($back->sentence)->toContain(' from Added later: ')
        ->and(DB::table('users')->value('name'))->toBe('Edited during the download')
        ->and(app()->maintenanceMode()->active())->toBeFalse();
});

it('runs this Teme’s newer migrations on an older backup, and leaves the operator’s own maintenance on', function (): void {
    ($this->backedUp)();
    // This Teme gains a migration after the backup, run here, as an update does.
    $this->folders[] = $folder = TemporaryRepository::freshFolder();
    is_dir($folder) || mkdir($folder, 0700, true);
    file_put_contents($folder.'/2099_01_01_000000_create_restore_probe_table.php', <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('restore_probe', function (Blueprint $table): void {
                    $table->id();
                });
            }
        };
        PHP);
    app('migrator')->path($folder);
    Artisan::call('migrate', ['--force' => true]);
    DB::table('restore_probe')->insert(['id' => 7]);
    $theirs = ['except' => [], 'redirect' => null, 'retry' => 30, 'refresh' => null, 'secret' => 'the-operators', 'status' => 503, 'template' => null];
    app()->maintenanceMode()->activate($theirs);
    $steps = [];

    $result = app(RestoreSite::class)->run(new RestoreRequest(withoutSafetyBackup: true), function (string $step) use (&$steps): void {
        $steps[] = $step;
    });

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and($result->safetyRunId)->toBeNull()
        ->and($steps)->toContain('Removing 1 table the backup doesn’t have.')
        ->and($steps)->toContain('Running this Teme’s newer migrations.')
        ->and($steps)->toContain('Leaving the site in maintenance, as it was before the restore.')
        ->and(BackupRun::query()->where('kind', BackupRunKind::Restore->value)->sole()->figures['migrations_run'])->toBe(1)
        ->and(Schema::hasTable('restore_probe'))->toBeTrue()
        ->and(DB::table('restore_probe')->count())->toBe(0)
        ->and(app()->maintenanceMode()->data())->toBe($theirs)
        ->and($result->siteOpen)->toBeFalse();
});

it('stops before this Teme’s newer migrations when the deploy lock is lost, the database restored', function (): void {
    $runId = ($this->backedUp)();
    // This Teme gains a migration after the backup, as in the test above.
    $this->folders[] = $folder = TemporaryRepository::freshFolder();
    is_dir($folder) || mkdir($folder, 0700, true);
    file_put_contents($folder.'/2099_01_01_000000_create_restore_probe_table.php', <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('restore_probe', function (Blueprint $table): void {
                    $table->id();
                });
            }
        };
        PHP);
    app('migrator')->path($folder);
    Artisan::call('migrate', ['--force' => true]);

    $result = app(RestoreSite::class)->run(new RestoreRequest(withoutSafetyBackup: true), function (string $step): void {
        if ($step === 'Running this Teme’s newer migrations.') {
            // The restore's own lock session ends, as a killed backend's does; the backup lock's stays.
            $pid = DB::connection(DeployLock::CONNECTION)->scalar('SELECT pg_backend_pid()');
            DB::select('SELECT pg_terminate_backend(?)', [$pid]);
        }
    });

    expect($result->succeeded)->toBeFalse()
        ->and($result->stage)->toBe(RestoreStage::DatabaseRestored)
        ->and($result->sentence)->toBe("The deploy lock was lost, so the restore stopped before running migrations: a deploy may have started beside it. The database is restored but the restore didn’t finish, so the site stays closed. Run php artisan teme:backup:restore {$runId} again to finish it.")
        ->and($result->siteOpen)->toBeFalse()
        ->and(Schema::hasTable('restore_probe'))->toBeFalse();
});
