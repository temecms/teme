<?php

declare(strict_types=1);

use App\Http\Middleware\StartSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * A background lookup never writes the session back over a save made beside
 * it, whose message would be lost (issue 1923).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('editor'));
    // Signs the session in, as the first page does.
    $this->get('/admin/tools/redirects')->assertOk();
});

it('keeps a message for the next page through any number of lookups', function (): void {
    session()->flash('note', 'Redirect added.');

    foreach (range(1, 3) as $n) {
        $this->getJson('/admin/content/link-targets?q=/news/')->assertOk();
    }

    expect(session('note'))->toBe('Redirect added.');

    // The page shows it, and the one after no longer does.
    $this->get('/admin/tools/redirects')->assertOk();
    $this->get('/admin/tools/redirects')->assertOk();
    expect(session('note'))->toBeNull();
});

it('still writes what a request for JSON puts in the session itself, such as a passkey’s challenge', function (): void {
    $lookup = Request::create('/admin/content/link-targets', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);

    app(StartSession::class)->handle($lookup, function (Request $request): Response {
        $request->session()->put('challenge', 'abc');
        $request->session()->flash('note', 'New.');

        return new Response;
    });

    // Written, so its flash has aged once: the next page is its last.
    expect(session('challenge'))->toBe('abc')->and(session('_flash.old'))->toBe(['note']);
});

it('runs in Laravel’s place, before anything that reads the session', function (): void {
    $web = app(Kernel::class)->getMiddlewareGroups()['web'];

    expect($web)->toContain(StartSession::class)->not->toContain(Illuminate\Session\Middleware\StartSession::class)
        ->and(app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('content.link-targets')))->toContain(StartSession::class);
});
