<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Media\MediaDisks;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Illuminate\Foundation\MaintenanceModeManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Backups\CommittedMedia;
use Tests\Fixtures\Backups\OtherSession;
use Tests\Fixtures\Backups\RunnableBackups;
use Tests\Fixtures\Backups\ScratchSite;
use Tests\Fixtures\Backups\TemporaryRepository;
use Tests\Fixtures\Deployment\DeployLockSession;

// Set-up shared by RestoreSiteTest and RestoreSiteStopsTest. Two files, so CI can run them on two processes.

if (! function_exists('restoreSiteSetUp')) {
    /**
     * Gives the test a site it can back up, change and restore.
     */
    function restoreSiteSetUp(object $test): void
    {
        app()->instance(Elevation::class, new OperatorElevation);
        $test->site = null;
        $test->backups = null;
        $test->media = new CommittedMedia;
        $test->folders = [];
        $test->later = null;
        // A scratch site with a person, an image and one place, backed up: the backup's run ID.
        $test->backedUp = function () use ($test): string {
            $test->site = ScratchSite::open();
            // The production setting: the flag lives in the table the restore replaces (docs/studies/deployment.md).
            config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'database', 'page_cache.enabled' => true]);
            app()->forgetInstance(MaintenanceModeManager::class);
            $test->backups = RunnableBackups::atFolders(1);
            User::factory()->create(['name' => 'Before the backup']);
            $test->image = $test->media->image();
            $backup = app(BackupSite::class)->run(BackupTrigger::Command);
            expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

            return $backup->runId;
        };
        // What happens to the site after the backup.
        $test->changeIt = function () use ($test): void {
            DB::table('users')->update(['name' => 'After the backup']);
            MediaDisks::originals()->put("{$test->image}/1/original.jpg", 'changed after the backup');
            MediaDisks::public()->put('stray/after-the-backup.webp', 'not in the backup');
            Cache::store('database')->put('teme.after', 'cached after the backup', 600);
        };
    }

    /**
     * Removes everything the test's site left on the disk and in PostgreSQL.
     */
    function restoreSiteTearDown(object $test): void
    {
        $test->backups?->delete();
        $test->later?->delete();
        $test->media->delete();
        OtherSession::close();
        DeployLockSession::close();
        $test->site?->close();

        foreach ($test->folders as $folder) {
            TemporaryRepository::remove($folder);
        }
    }
}
