<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Backups\Restore\RestoreRequest;
use App\Domain\Backups\Restore\RestoreSite;
use App\Domain\Status\Checks\ExtensionsFromBackup;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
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
    $steps = [];

    $result = app(RestoreSite::class)->run(new RestoreRequest, function (string $step) use (&$steps): void {
        $steps[] = $step;
    });

    $asked = DB::table('extension_requests')->where('status', 'requested')->get();

    expect($result->succeeded)->toBeTrue($result->sentence)
        ->and($steps)->toContain('Asking for the plugins and themes the backup listed.')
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
