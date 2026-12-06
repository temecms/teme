<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses to lazy load a relation outside production, so a missing eager load fails a test (issue 940)', function (): void {
    $this->seed(RoleSeeder::class);
    User::factory()->count(2)->create()->each->assignRole('author');
    $user = User::query()->get()->first();

    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(fn () => $user->roles)->toThrow(RuntimeException::class, 'lazy loading is disabled')
        ->and(User::query()->with('roles')->get()->first()->roles)->toHaveCount(1);
});
