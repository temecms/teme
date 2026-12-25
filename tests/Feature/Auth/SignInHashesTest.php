<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->person = User::factory()->create(['password' => Hash::make('password')])->assignRole('editor');

    // The site's own hasher, counting the passwords it checks.
    $this->counter = new class(Hash::driver()) implements Hasher
    {
        public int $checks = 0;

        public function __construct(private readonly Hasher $real) {}

        public function info($hashedValue): array
        {
            return $this->real->info($hashedValue);
        }

        public function make($value, array $options = []): string
        {
            return $this->real->make($value, $options);
        }

        public function check($value, $hashedValue, array $options = []): bool
        {
            $this->checks++;

            return $this->real->check($value, $hashedValue, $options);
        }

        public function needsRehash($hashedValue, array $options = []): bool
        {
            return $this->real->needsRehash($hashedValue, $options);
        }
    };
    $counter = $this->counter;
    Hash::extend('counting', fn (): Hasher => $counter);
    config(['hashing.driver' => 'counting']);
    app('auth')->forgetGuards();
});

it('checks the password once to sign in, and once to refuse a wrong one (issue 1071)', function (string $password, bool $in): void {
    $this->post('/admin/login', ['email' => $this->person->email, 'password' => $password]);

    expect($this->counter->checks)->toBe(1)
        ->and(auth()->check())->toBe($in);
})->with(['the right password' => ['password', true], 'a wrong one' => ['wrong', false]]);

it('still asks an account with two-factor sign-in for its code, and never before the password is right', function (): void {
    $person = User::factory()->withTwoFactor()->create(['password' => Hash::make('password')])->assignRole('editor');

    $this->post('/admin/login', ['email' => $person->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/admin/login', ['email' => $person->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

    expect(auth()->check())->toBeFalse();
});
