<?php

declare(strict_types=1);

use App\Domain\Users\Actors;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Issue 946: the page cache never stores a page whose render saw a person,
 * whether someone was signed in for the request or Actors kept anyone, even
 * when the request carried no sign-in marker.
 */
beforeEach(function (): void {
    $this->freezeSecond();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->person = User::factory()->create(['name' => 'Jane Doe'])->assignRole('author');
    $this->signInMidRequest = false;
    $this->keepMidRequest = false;
    $this->guard = null;
    $this->folder = cacheOn();

    // A public page that greets whoever its render sees.
    Route::middleware('public')->get('cache-probe/greeting', function () {
        if ($this->signInMidRequest) {
            Auth::guard($this->guard)->setUser($this->person);
        }

        if ($this->keepMidRequest) {
            app(Actors::class)->keep($this->person);
        }

        return response('<p>Hello '.(Auth::guard($this->guard)->user()->name ?? 'reader').'</p>');
    });
});

afterEach(fn () => cacheOff($this->folder));

/**
 * What the next request starts with on a worker: nobody signed in, and the
 * request's scoped instances, Actors among them, made afresh.
 */
function personInRenderNextRequest(): void
{
    Auth::forgetGuards();
    app()->forgetScopedInstances();
}

it('still stores a normal anonymous render', function (): void {
    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->assertSee('Hello reader');
    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'HIT')->assertSee('Hello reader');
});

it('refuses a render where a person was signed in mid-request, and draws the next anonymous reader a fresh page', function (): void {
    $this->signInMidRequest = true;

    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'BYPASS (person in render)')->assertSee('Hello Jane Doe');

    expect(cacheEntry('/cache-probe/greeting'))->toBeNull();

    $this->signInMidRequest = false;
    personInRenderNextRequest();

    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'MISS')->assertSee('Hello reader')->assertDontSee('Jane Doe');
    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'HIT')->assertDontSee('Jane Doe');
});

it('refuses a render while Actors keeps anyone', function (): void {
    $this->keepMidRequest = true;

    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'BYPASS (person in render)');

    expect(cacheEntry('/cache-probe/greeting'))->toBeNull();

    $this->keepMidRequest = false;
    personInRenderNextRequest();

    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'MISS');
});

it('refuses a render where a person was signed in on a guard that isn\'t the default', function (): void {
    config(['auth.guards.readers' => ['driver' => 'session', 'provider' => 'users']]);
    $this->guard = 'readers';
    $this->signInMidRequest = true;

    addrGet('/cache-probe/greeting')->assertOk()->assertHeader('X-Teme-Cache', 'BYPASS (person in render)')->assertSee('Hello Jane Doe');

    expect(cacheEntry('/cache-probe/greeting'))->toBeNull();
});
