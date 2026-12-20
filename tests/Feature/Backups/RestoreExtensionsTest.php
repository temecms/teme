<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Backups\Restore\RestoreRequest;
use App\Domain\Backups\Restore\RestoreSite;
use App\Domain\Backups\Tools\BackupSnapshots;
use App\Domain\Backups\Tools\PostgresTools;
use App\Domain\Backups\Tools\Restic;
use App\Domain\Extensions\Installer\ProjectFile;
use App\Domain\Status\Checks\ExtensionsFromBackup;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Illuminate\Foundation\MaintenanceModeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Backups\CommittedMedia;
use Tests\Fixtures\Backups\RunnableBackups;
use Tests\Fixtures\Backups\ScratchSite;

require_once __DIR__.'/../Extensions/Admin/support.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    // The production setting, as the other restore tests use: the flag lives in this worker's database. The file
    // driver's flag is one file every parallel worker reads, so a restore here would close the site for them all.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'database']);
    app()->forgetInstance(MaintenanceModeManager::class);
    $this->site = null;
    $this->backups = null;
    $this->media = new CommittedMedia;
    $this->roots = [];
});

afterEach(function (): void {
    $this->backups?->delete();
    $this->media->delete();
    $this->site?->close();

    foreach ($this->roots as $root) {
        File::deleteDirectory($root);
    }
});

it('asks for the backup’s plugins and themes again after a restore, through the usual requests, and installs nothing itself (issue 643)', function (): void {
    $this->site = ScratchSite::open();
    $old = $this->roots[] = extFolder([
        'acme/hello' => ['type' => 'teme-plugin', 'version' => '1.4.2'],
        'acme/skin' => ['type' => 'teme-theme', 'version' => '2.0.1'],
        'acme/private' => ['type' => 'teme-plugin', 'version' => '3.0.0', 'source' => 'upload'],
    ]);
    $release = $old.'/releases/'.basename((string) readlink($old.'/current'));
    file_put_contents($release.'/composer.lock', json_encode(['packages' => [
        ['name' => 'acme/hello', 'version' => '1.4.2', 'type' => 'teme-plugin'],
        ['name' => 'acme/skin', 'version' => '2.0.1', 'type' => 'teme-theme'],
        ['name' => 'acme/private', 'version' => '3.0.0', 'type' => 'teme-plugin'],
    ]]));
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

    // A new server: an extensions folder with nothing installed yet.
    $new = $this->roots[] = extFolder();
    $before = json_encode(File::allFiles($new, true));
    $plan = app(RestoreSite::class)->preflight(new RestoreRequest);
    $steps = [];

    $result = app(RestoreSite::class)->run(new RestoreRequest, function (string $step) use (&$steps): void {
        $steps[] = $step;
    });

    $asked = DB::table('extension_requests')->where('status', 'requested')->get();

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and($plan->notes)->toContain('After the restore, Teme will ask for 3 plugins and themes: acme/hello, acme/skin, acme/private.')
        // After the media and the smoke test, just before the site opens again.
        ->and(array_search('Asking for the plugins and themes the backup listed.', $steps, true))->toBeGreaterThan(array_search('Checking that the site answers.', $steps, true))
        ->and(array_search('Asking for the plugins and themes the backup listed.', $steps, true))->toBeLessThan(array_search('Opening the site again.', $steps, true))
        // One request may be open: the first is asked for, the second waits for the installer's next pass.
        ->and($asked->pluck('package')->all())->toBe(['acme/hello'])
        ->and($asked[0]->constraint)->toBe('1.4.2')
        ->and(DB::table('restored_extensions')->where('state', 'pending')->pluck('package')->all())->toBe(['acme/skin'])
        ->and(DB::table('restored_extensions')->where('state', 'failed')->pluck('package')->all())->toBe(['acme/private'])
        ->and(DB::table('restored_extensions')->pluck('run_id')->unique()->all())->toBe([$backup->runId])
        ->and(implode(' ', $result->notes))->toContain('2 plugins and themes the backup listed are asked for again')->toContain('acme/private: That upload is gone.')
        ->and(app(ExtensionsFromBackup::class)->banner()?->message)->toContain('acme/private')
        // Only the installer writes the folder: the restore left it as it found it, and ran no Composer (there is no vendor folder, and no release was made).
        ->and(json_encode(File::allFiles($new, true)))->toBe($before);
});

it('restores onto a fresh server a site whose plugin and active theme came from the admin, then asks for both (issue 1223)', function (): void {
    $this->site = ScratchSite::open();
    $old = $this->roots[] = extFolder([
        'acme/hello' => ['type' => 'teme-plugin', 'version' => '1.4.2'],
        'acme/skin' => ['type' => 'teme-theme', 'version' => '2.0.1'],
    ]);
    $release = $old.'/releases/'.basename((string) readlink($old.'/current'));
    file_put_contents($release.'/composer.lock', json_encode(['packages' => [
        ['name' => 'acme/hello', 'version' => '1.4.2', 'type' => 'teme-plugin'],
        ['name' => 'acme/skin', 'version' => '2.0.1', 'type' => 'teme-theme'],
    ]]));
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

    // The manifest as the old server wrote it: its packages held the folder's, its own project among them, and its theme was the folder's.
    $repository = $this->backups->repositories[0]->repository;
    $restic = app(Restic::class);
    $part = $this->backups->runsAt(0)[0]->parts[BackupSnapshots::MANIFEST];
    $manifest = $restic->run($repository, ['dump', $part, BackupSnapshots::MANIFEST_FILE])->json();
    $manifest['packages'] = [...$manifest['packages'], ProjectFile::NAME => '1.0.0+no-version-set', 'acme/hello' => '1.4.2', 'acme/skin' => '2.0.1'];
    $manifest['theme'] = ['code' => 'skin', 'version' => '2.0.1'];
    $made = $restic->run($repository, ['backup', ...BackupSnapshots::partFlags($backup->runId, BackupSnapshots::MANIFEST), '--stdin', '--stdin-filename', BackupSnapshots::MANIFEST_FILE], input: json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    $forgotten = $restic->run($repository, ['forget', $part]);
    expect($made->succeeded())->toBeTrue($made->detail())->and($forgotten->succeeded())->toBeTrue($forgotten->detail());

    // A fresh server: an extensions folder with nothing installed, and no such theme.
    $this->roots[] = extFolder();
    $plan = app(RestoreSite::class)->preflight(new RestoreRequest);
    $result = app(RestoreSite::class)->run(new RestoreRequest);

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and($plan->notes)->toContain('The backup’s theme, skin 2.0.1, is installed again after the restore, with the other plugins and themes. Until it is, the public site shows Teme’s plain fallback pages.')
        ->and($plan->notes)->toContain('After the restore, Teme will ask for 2 plugins and themes: acme/hello, acme/skin.')
        ->and(implode(' ', $plan->notes))->not->toContain(ProjectFile::NAME)
        // The installer's requests follow: the first now, the theme on its next pass.
        ->and(DB::table('extension_requests')->where('status', 'requested')->pluck('package')->all())->toBe(['acme/hello'])
        ->and(DB::table('restored_extensions')->where('state', 'pending')->pluck('package')->all())->toBe(['acme/skin']);
});

it('restores a backup that holds no list as before, asking for nothing', function (): void {
    $this->site = ScratchSite::open();
    config(['teme.extensions.path' => '']);
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

    $result = app(RestoreSite::class)->run(new RestoreRequest);

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and(DB::table('extension_requests')->count())->toBe(0)
        ->and(DB::table('restored_extensions')->count())->toBe(0);
});

it('restores a backup whose dump an older Teme compressed, as the new ones are not', function (): void {
    $this->site = ScratchSite::open();
    config(['teme.extensions.path' => '']);
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();
    User::factory()->create(['name' => 'Before the backup']);
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    expect($backup->succeeded)->toBeTrue((string) $backup->sentence);

    // Make the run's database part again the way an older Teme did: pg_dump's own compression, which is its default.
    $repository = $this->backups->repositories[0]->repository;
    $restic = app(Restic::class);
    $postgres = app(PostgresTools::class);
    $old = $this->backups->runsAt(0)[0]->parts[BackupSnapshots::DATABASE];
    $oldCommand = array_values(array_diff($postgres->dumpCommand(), ['--compress=0']));
    $made = $restic->run($repository, ['backup', ...BackupSnapshots::partFlags($backup->runId, BackupSnapshots::DATABASE), '--stdin-filename', BackupSnapshots::DUMP_FILE, '--stdin-from-command', '--', ...$oldCommand], environment: $postgres->environment());
    $forgotten = $restic->run($repository, ['forget', $old]);

    expect($oldCommand)->not->toContain('--compress=0')
        ->and($made->succeeded())->toBeTrue($made->detail())
        ->and($forgotten->succeeded())->toBeTrue($forgotten->detail());

    $result = app(RestoreSite::class)->run(new RestoreRequest);

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and(DB::table('users')->pluck('name')->all())->toBe(['Before the backup']);
});
