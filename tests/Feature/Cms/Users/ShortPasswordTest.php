<?php

declare(strict_types=1);

use App\Domain\Users\Operations\Input\InviteUserInput;
use App\Domain\Users\Operations\InviteUser;
use App\Domain\Users\SetupCode;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    cmSettings(['password_check_breached' => false], 'security');
});

/** Each place a password is chosen: what to send, and whose password to look at after. */
dataset('places a password is chosen', [
    'the setup page' => [fn (): array => [
        fn (array $fields) => test()->post('/admin/setup', [
            'code' => app(SetupCode::class)->forThisSite(),
            'site_title' => 'The Garden City Ledger',
            'timezone' => 'UTC',
            'name' => 'Ada Obi',
            'email' => 'ada@example.com',
            ...$fields,
        ]),
        fn (): ?string => User::query()->where('email', 'ada@example.com')->first()?->password,
    ]],
    'an invitation' => [function (): array {
        test()->withElevation();
        $admin = User::factory()->create();
        $admin->assignRole('administrator');
        $invited = app(InviteUser::class)->execute(new InviteUserInput('New Person', 'new@example.com', 'editor', (string) $admin->id, deliver: false));

        return [
            fn (array $fields) => test()->post('/admin/invitation', ['email' => 'new@example.com', 'token' => $invited['token'], ...$fields]),
            fn (): ?string => User::query()->findOrFail($invited['userId'])->password,
        ];
    }],
    'a password reset' => [function (): array {
        $user = User::factory()->create();

        return [
            fn (array $fields) => test()->post(route('password.update'), ['email' => $user->email, 'token' => Password::broker()->createToken($user), ...$fields]),
            fn (): ?string => $user->refresh()->password,
        ];
    }],
    'the account’s Security page' => [function (): array {
        $user = User::factory()->create();

        return [
            fn (array $fields) => test()->actingAs($user)->put('/admin/account/password', ['current_password' => 'password', ...$fields]),
            fn (): ?string => $user->refresh()->password,
        ];
    }],
]);

it('takes a short password only with the tick, wherever one is chosen (issue 1241)', function (array $place): void {
    [$send, $stored] = $place;
    $short = ['password' => 'ab12', 'password_confirmation' => 'ab12'];
    $before = $stored();

    $send($short)->assertSessionHasErrors(['password' => 'This password is short, so it’s easy to guess. Choose a longer one, or tick “Use this short password anyway”.']);
    expect($stored())->toBe($before);

    $send([...$short, 'short_password' => 'on'])->assertSessionHasNoErrors();
    expect(Hash::check('ab12', (string) $stored()))->toBeTrue();
})->with('places a password is chosen');

it('asks for no tick from eight characters, counted as characters and not bytes', function (array $place): void {
    [$send, $stored] = $place;

    $send(['password' => 'ñandúes8', 'password_confirmation' => 'ñandúes8'])->assertSessionHasNoErrors();
    expect(Hash::check('ñandúes8', (string) $stored()))->toBeTrue();
})->with('places a password is chosen');

it('refuses a password under the site’s own minimum whatever is ticked', function (array $place): void {
    [$send, $stored] = $place;
    cmSettings(['password_check_breached' => false, 'password_min_length' => 6], 'security');
    $before = $stored();

    $send(['password' => 'ab12', 'password_confirmation' => 'ab12', 'short_password' => 'on'])->assertSessionHasErrors('password');
    expect($stored())->toBe($before);
})->with('places a password is chosen');
