<?php

declare(strict_types=1);

use App\Domain\Meaning\Operations\Input\PrepareEmbeddingsInput;
use App\Domain\Meaning\Operations\PrepareEmbeddings;
use App\Domain\Meaning\Store\MeaningTables;
use App\Domain\Meaning\Store\PostgresEmbeddingStore;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Meaning\Pgvector;

uses(RefreshDatabase::class);

// pgvector installed by a superuser after the migrations ran, as on a site updated to it (issue 948).
beforeEach(function (): void {
    Pgvector::install(tables: false);
    $this->seed(RoleSeeder::class);
});

it('makes the tables from the shell once pgvector is installed, and changes nothing the second time', function (): void {
    expect(MeaningTables::exist())->toBeFalse();

    $this->artisan('teme:embeddings:prepare')->expectsOutputToContain('The tables for search by meaning are ready.')->assertSuccessful();
    $this->artisan('teme:embeddings:prepare')->expectsOutputToContain('The tables for search by meaning are ready.')->assertSuccessful();

    expect(MeaningTables::exist())->toBeTrue();
});

it('takes, in the migration, the lock that making the tables takes', function (): void {
    $migration = require database_path('migrations/2027_12_20_100000_create_embedding_tables.php');
    $other = DB::connectUsing('meaning_other_maker', [...DB::connection()->getConfig(), 'name' => 'meaning_other_maker']);
    $free = function () use ($other): bool {
        $taken = (bool) $other->selectOne('SELECT pg_try_advisory_lock(hashtext(?)) AS taken', [PostgresEmbeddingStore::LOCK])->taken;
        $other->select('SELECT pg_advisory_unlock_all()');

        return $taken;
    };

    try {
        expect($free())->toBeTrue();

        $migration->up();

        expect($free())->toBeFalse()
            ->and(MeaningTables::exist())->toBeTrue();
    } finally {
        DB::purge('meaning_other_maker');
    }
});

it('makes the tables for a person who manages the AI settings', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');

    expect(app(PrepareEmbeddings::class)->execute(new PrepareEmbeddingsInput((string) $admin->id)))->toBe(PrepareEmbeddings::READY)
        ->and(MeaningTables::exist())->toBeTrue();
});

it('writes nothing when the person may not manage the AI settings, or no operator is there', function (?string $role): void {
    $actorId = $role === null ? null : (string) User::factory()->create()->assignRole($role)->id;

    expect(fn () => app(PrepareEmbeddings::class)->execute(new PrepareEmbeddingsInput($actorId)))
        ->toThrow(AuthorizationException::class, 'Not permitted to prepare search by meaning.')
        ->and(MeaningTables::exist())->toBeFalse();
})->with([
    'an editor' => ['editor'],
    'nobody, outside the shell' => [null],
]);
