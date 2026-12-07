<?php

declare(strict_types=1);

use App\Domain\Support\LazyLoadingGuard;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    User::factory()->count(2)->create()->each->assignRole('author');
});

afterEach(function (): void {
    // Back to how Teme's own tests run.
    LazyLoadingGuard::configure(production: false, testing: true);
});

it('refuses to lazy load a relation outside production, so a missing eager load fails a test (issue 940)', function (): void {
    $user = User::query()->get()->first();

    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(fn () => $user->roles)->toThrow(RuntimeException::class, 'lazy loading is disabled')
        ->and(User::query()->with('roles')->get()->first()->roles)->toHaveCount(1);
});

it('logs a lazy load on a site that is not in production, and still answers (issue 940)', function (): void {
    LazyLoadingGuard::configure(production: false, testing: false);
    Log::spy();

    $user = User::query()->get()->first();

    expect($user->roles)->toHaveCount(1)
        ->and($user->relationLoaded('roles'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['model' => User::class, 'relation' => 'roles'],
    );
});

it('does nothing about a lazy load in production (issue 940)', function (): void {
    LazyLoadingGuard::configure(production: true, testing: false);
    Log::spy();

    $user = User::query()->get()->first();

    expect(Model::preventsLazyLoading())->toBeFalse()
        ->and($user->roles)->toHaveCount(1);

    Log::shouldNotHaveReceived('warning');
});
