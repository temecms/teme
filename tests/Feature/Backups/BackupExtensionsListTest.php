<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Backups\ExtensionsList;
use App\Domain\Backups\Tools\BackupSnapshots;
use App\Domain\Backups\Tools\Restic;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Backups\CommittedMedia;
use Tests\Fixtures\Backups\RunnableBackups;

require_once __DIR__.'/../Extensions/Admin/support.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    $this->media = new CommittedMedia;
    $this->backups = null;
});

afterEach(function (): void {
    $this->backups?->delete();
    $this->media->delete();
    $root = config('teme.extensions.path');

    if (is_string($root) && str_contains($root, 'teme-ext-admin-')) {
        File::deleteDirectory($root);
    }
});

it('keeps the extensions folder’s composer.json and composer.lock with every backup (issue 643)', function (): void {
    $root = extFolder(['acme/hello' => ['type' => 'teme-plugin', 'version' => '1.4.2']]);
    $release = $root.'/releases/'.basename((string) readlink($root.'/current'));
    file_put_contents($release.'/composer.lock', json_encode(['packages' => [['name' => 'acme/hello', 'version' => '1.4.2', 'type' => 'teme-plugin']]]));
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();

    $steps = [];
    $result = app(BackupSite::class)->run(BackupTrigger::Command, progress: function (string $step) use (&$steps): void {
        $steps[] = $step;
    });
    $run = $this->backups->runsAt(0)[0];
    $held = app(Restic::class)->run($this->backups->repositories[0]->repository, ['dump', $run->parts[BackupSnapshots::EXTENSIONS] ?? 'none', BackupSnapshots::EXTENSIONS_FILE])->json();

    expect($result->succeeded)->toBeTrue((string) $result->sentence)
        ->and($run->complete())->toBeTrue()
        // The step it takes is counted, so its progress isn't full before the end (issue 1569).
        ->and($steps)->toHaveCount(BackupSite::steps(1, ExtensionsList::current() !== null))
        ->and(array_keys($run->parts))->toContain(BackupSnapshots::EXTENSIONS)
        ->and($held['composer.json'])->toBe(file_get_contents($release.'/composer.json'))
        ->and($held['composer.lock'])->toBe(file_get_contents($release.'/composer.lock'))
        // Two files' text, and no package's code.
        ->and(array_keys($held))->toBe(['composer.json', 'composer.lock'])
        ->and(ExtensionsList::read($held)['project']['require'] ?? null)->toHaveKey('acme/hello');
});

it('makes no list part on a server with no extensions folder, and the run is still whole', function (): void {
    config(['teme.extensions.path' => '']);
    $this->backups = RunnableBackups::atFolders(1);
    $this->media->image();

    $result = app(BackupSite::class)->run(BackupTrigger::Command);
    $run = $this->backups->runsAt(0)[0];

    expect($result->succeeded)->toBeTrue((string) $result->sentence)
        ->and($run->complete())->toBeTrue()
        ->and($run->parts)->not->toHaveKey(BackupSnapshots::EXTENSIONS);
});
