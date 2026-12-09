<?php

declare(strict_types=1);

use App\Domain\Hooks\HookDispatcher;
use App\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Teme\Contracts\Hooks\HookRefused;
use Teme\Contracts\People\PersonSignedIn;
use Teme\Contracts\People\PersonSignedOut;
use Teme\Contracts\People\SignInFailed;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'editor@example.com', 'password' => 'correct-horse-battery-staple']);
});

/**
 * Listens as core does, to what the sign-in hooks tell, and gathers it.
 *
 * @return object{items: list<object>}
 */
function signInHeard(): object
{
    $heard = (object) ['items' => []];
    $core = app(HookDispatcher::class)->subscriber('core');

    foreach ([PersonSignedIn::class, SignInFailed::class, PersonSignedOut::class] as $hook) {
        $core->on($hook, function (object $payload) use ($heard): void {
            $heard->items[] = $payload;
        });
    }

    return $heard;
}

function signInAttempt(string $email, string $password): void
{
    test()->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])->post('/admin/login', ['email' => $email, 'password' => $password]);
    Auth::forgetGuards();
}

it('tells a listener once when a person signs in, with their account ID and address only', function (): void {
    $heard = signInHeard();

    signInAttempt('editor@example.com', 'correct-horse-battery-staple');

    expect($heard->items)->toHaveCount(1)
        ->and($heard->items[0])->toBeInstanceOf(PersonSignedIn::class)
        ->and($heard->items[0]->personId)->toBe((string) $this->user->id)
        ->and($heard->items[0]->address)->toBe('198.51.100.20')
        ->and(json_encode($heard->items[0]))->not->toContain('editor@example.com')->not->toContain('correct-horse');
});

it('tells a listener why a sign-in failed, never the email or password typed', function (): void {
    $heard = signInHeard();

    signInAttempt('nobody@example.com', 'a-password-nobody-has');
    signInAttempt('editor@example.com', 'wrong-horse-battery-staple');

    expect($heard->items)->toHaveCount(2)
        ->and($heard->items[0])->toBeInstanceOf(SignInFailed::class)
        ->and([$heard->items[0]->reason, $heard->items[1]->reason])->toBe([SignInFailed::UNKNOWN_PERSON, SignInFailed::WRONG_PASSWORD])
        ->and($heard->items[0]->address)->toBe('198.51.100.20')
        ->and(json_encode($heard->items))->not->toContain('example.com')->not->toContain('nobody-has')->not->toContain('horse');
});

it('tells a listener a sign-in was held back for too many tries', function (): void {
    $heard = signInHeard();

    foreach (range(1, 6) as $attempt) {
        signInAttempt('editor@example.com', 'wrong-horse-battery-staple');
    }

    expect(array_map(fn (SignInFailed $failed): string => $failed->reason, $heard->items))->toBe([
        ...array_fill(0, 5, SignInFailed::WRONG_PASSWORD),
        SignInFailed::THROTTLED,
    ]);
});

it('tells a listener a two-factor code was wrong', function (): void {
    $heard = signInHeard();

    event(new TwoFactorAuthenticationFailed($this->user));
    app()->make(DeferredCallbackCollection::class)->invoke();

    expect($heard->items)->toHaveCount(1)
        ->and($heard->items[0]->reason)->toBe(SignInFailed::TWO_FACTOR);
});

it('tells a listener when a person signs out, with their account ID only', function (): void {
    $heard = signInHeard();

    $this->actingAs($this->user)->post(route('logout'));

    expect($heard->items)->toHaveCount(1)
        ->and($heard->items[0])->toBeInstanceOf(PersonSignedOut::class)
        ->and($heard->items[0]->personId)->toBe((string) $this->user->id);
});

it('does not tell a listener of a sign-out nobody was signed in for', function (): void {
    $heard = signInHeard();

    event(new Logout('web', null));
    app()->make(DeferredCallbackCollection::class)->invoke();

    expect($heard->items)->toBe([]);
});

it('signs the person in whatever a listener does', function (): void {
    $core = app(HookDispatcher::class)->subscriber('core');
    $core->on(PersonSignedIn::class, function (): never {
        throw new RuntimeException('A listener that fails.');
    });
    $later = signInHeard();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->post('/admin/login', ['email' => 'editor@example.com', 'password' => 'correct-horse-battery-staple'])
        ->assertRedirect();

    expect(Auth::check())->toBeTrue()
        ->and($later->items)->toHaveCount(1);
});

it('builds nothing when no plugin listens', function (): void {
    signInAttempt('editor@example.com', 'correct-horse-battery-staple');

    expect(app(HookDispatcher::class)->wants(PersonSignedIn::class))->toBeFalse();
});

it('lets only a plugin granted people.signins listen', function (): void {
    $without = app(HookDispatcher::class)->subscriber('tests/sharely', ['people.read']);
    $with = app(HookDispatcher::class)->subscriber('tests/sharely', ['people.signins']);

    expect(fn () => $without->on(PersonSignedIn::class, fn (PersonSignedIn $hook) => null))->toThrow(HookRefused::class, 'people.signins')
        ->and($with->on(SignInFailed::class, fn (SignInFailed $hook) => null))->not->toBeNull();
});
