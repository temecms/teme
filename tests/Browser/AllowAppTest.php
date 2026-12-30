<?php

declare(strict_types=1);

use App\Domain\ManageApi\Models\ApiKey;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * The page an app that connects by signing in sends its person to (issue
 * 1880), in a real browser: signed out first, as most people arrive.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    ManageApiFixture::on(1000);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    // The app listens on this computer; the site's own health page stands in for it.
    $this->address = function (mixed $page, string $name = 'My AI app'): string {
        $back = $page->script('location.origin').'/up';
        $app = (string) $this->postJson('/mcp/oauth/register', ['client_name' => $name, 'redirect_uris' => [$back]])->assertCreated()->json('client_id');

        return '/mcp/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $app, 'redirect_uri' => $back, 'scope' => 'mcp:use', 'state' => 'st4te',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);
    };
});

it('signs the person in, lets them choose, and sends them back to the app', function (): void {
    $page = visit('/admin/login');
    $page->navigate(($this->address)($page))->assertPathIs('/admin/login')
        ->type('#email', $this->admin->email)->type('#password', 'password')->click('[data-test="login-button"]')
        ->assertPathIs('/mcp/oauth/authorize');
    cmWaitUntil($page, 'document.querySelector("h1")?.textContent === "What may My AI app do here?"');

    $page->assertSee('It works as you, Ada Admin')->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
    expect($page->script('document.querySelector("[data-test=access-set-publish]").getAttribute("data-state")'))->toBe('checked');

    // One tick away from a ready set is a person's own choice, and back again is the set.
    $page->click('[data-test="access-set-drafts"]')->click('[data-test="access-each"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=access-tick-media]") !== null');
    $page->click('[data-test="access-tick-media"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=access-each]").textContent.includes("Your own choice")');
    $page->click('[data-test="access-tick-media"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=access-set-drafts]").getAttribute("data-state") === "checked"');
    $page->click('[data-test="access-tick-media"]')->assertNoAccessibilityIssues();

    $page->click('[data-test="app-allow"]');
    cmWaitUntil($page, 'location.pathname === "/up" && location.search.includes("code=") && location.search.includes("state=st4te")');
    expect(ApiKey::query()->sole()->abilities)->toBe(['site.read', 'content.read', 'media.read', 'content.write', 'content.change']);
});

it('can’t allow nothing, and goes back with a no', function (): void {
    $page = cmSignIn($this->admin);
    $page->navigate(($this->address)($page, 'Another app'));
    cmWaitUntil($page, 'document.querySelector("[data-test=app-allow]") !== null');

    $page->click('[data-test="access-set-read"]')->click('[data-test="access-each"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=access-tick-read]") !== null');
    $page->click('[data-test="access-tick-read"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=app-allow]").disabled');

    $page->click('[data-test="app-refuse"]');
    cmWaitUntil($page, 'location.pathname === "/up" && location.search.includes("error=access_denied")');
    expect(ApiKey::query()->count())->toBe(0);
});

it('fits a phone', function (): void {
    $page = cmSignIn($this->admin)->resize(390, 844);
    $page->navigate(($this->address)($page));
    cmWaitUntil($page, 'document.querySelector("[data-test=app-allow]") !== null');
    $page->click('[data-test="access-each"]');
    cmWaitUntil($page, 'document.querySelector("[data-test=access-tick-tools]") !== null');

    expect($page->script('document.documentElement.scrollWidth <= innerWidth'))->toBeTrue();
    $page->screenshot(filename: 'allow-app-phone');
});
