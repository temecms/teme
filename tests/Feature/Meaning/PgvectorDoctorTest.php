<?php

declare(strict_types=1);

use App\Domain\Backups\BackupMode;
use App\Domain\Deployment\Health\Checks\Pgvector as PgvectorCheck;
use App\Domain\Deployment\Health\Doctor;
use App\Domain\Deployment\Health\Finding;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Meaning\EmbeddingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Backups\VerifyDatabase;
use Tests\Fixtures\Meaning\Pgvector;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Set before install(), which skips the test where the server has no pgvector.
    $this->spare = null;
    Pgvector::install(tables: false);
    VerifyDatabase::unnamed();
    $this->version = (string) DB::selectOne("SELECT extversion FROM pg_extension WHERE extname = 'vector'")->extversion;
    $this->findings = fn (): array => array_map(fn (Finding $finding): array => [$finding->severity, $finding->message], app(PgvectorCheck::class)->examine());
});

afterEach(function (): void {
    $this->spare?->drop();
});

it('is among the doctor’s checks', function (): void {
    expect(app(Doctor::class)->keys())->toContain('pgvector');
});

it('warns while pgvector is installed but its tables aren’t made, and says how to make them', function (): void {
    $findings = app(PgvectorCheck::class)->examine();

    expect($findings)->toEqual([new Finding(Severity::Warning, "pgvector {$this->version} is installed, but the tables search by meaning keeps aren't made yet.", 'Run php artisan teme:embeddings:prepare.')]);
});

it('says search by meaning can be switched on once the tables are made', function (): void {
    app(EmbeddingStore::class)->ensure();

    expect(($this->findings)())->toBe([[Severity::Ok, "pgvector {$this->version} is installed, and search by meaning can be switched on."]]);
});

it('warns when the spare database lacks pgvector, which the test restore then needs', function (): void {
    app(EmbeddingStore::class)->ensure();
    $this->spare = VerifyDatabase::make();

    expect(($this->findings)())->toBe([
        [Severity::Ok, "pgvector {$this->version} is installed, and search by meaning can be switched on."],
        [Severity::Warning, "The spare database {$this->spare->name} doesn't have pgvector, so the weekly test restore will fail."],
    ]);

    $this->spare->run('CREATE EXTENSION vector');

    expect(($this->findings)())->toHaveCount(1);
});

it('warns that a host’s temporary test restore database can’t have pgvector', function (): void {
    app(EmbeddingStore::class)->ensure();
    config(['teme.backup_mode' => BackupMode::HOST]);

    expect(($this->findings)()[1])->toBe([Severity::Warning, "The weekly test restore's temporary database can't have pgvector, so the test restore will fail."]);
});
