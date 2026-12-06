<?php

declare(strict_types=1);

use App\Domain\Backups\BackupSite;
use App\Domain\Backups\BackupTrigger;
use App\Domain\Backups\Verify\VerifyBackups;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Backups\OtherSession;
use Tests\Fixtures\Backups\RunnableBackups;
use Tests\Fixtures\Backups\VerifyDatabase;
use Tests\Fixtures\Meaning\CommittedVectors;
use Tests\Fixtures\Meaning\Pgvector;

uses(RefreshDatabase::class);

// A site holding vectors, backed up and test-restored as a server does it (issue 948).
beforeEach(function (): void {
    $this->vectors = null;
    $this->spare = null;
    $this->backups = null;
    Pgvector::offered();
    app()->instance(Elevation::class, new OperatorElevation);
    $this->vectors = CommittedVectors::make();
    $this->backups = RunnableBackups::atFolders(1);
});

afterEach(function (): void {
    $this->spare?->drop();
    $this->backups?->delete();
    $this->vectors?->delete();
    OtherSession::close();
});

it('backs up a site holding vectors and test-restores it into a spare database that has pgvector, as a role that isn’t a superuser', function (): void {
    $backup = app(BackupSite::class)->run(BackupTrigger::Command);
    $this->spare = VerifyDatabase::make(asRestrictedRole: true);
    $this->spare->run('CREATE EXTENSION vector');

    $result = app(VerifyBackups::class)->testRestore(BackupTrigger::Command);

    expect($backup->succeeded)->toBeTrue((string) $backup->sentence)
        ->and($result->succeeded)->toBeTrue((string) $result->sentence)
        ->and($this->spare->tables())->toBe([])
        ->and($this->spare->extensions())->toBe(['plpgsql', 'vector']);
});

it('fails the test restore, in words, when the spare database lacks pgvector', function (): void {
    app(BackupSite::class)->run(BackupTrigger::Command);
    $this->spare = VerifyDatabase::make(asRestrictedRole: true);

    $result = app(VerifyBackups::class)->testRestore(BackupTrigger::Command);

    expect($result->succeeded)->toBeFalse()
        ->and($result->sentence)->toBe(VerifyBackups::RESTORE_FAILED)
        ->and($this->spare->tables())->toBe([]);
});
