<?php

declare(strict_types=1);

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\Models\ApiKey;
use App\Domain\ManageApi\Operations\Input\RevokeApiKeyInput;
use App\Domain\ManageApi\Operations\RevokeApiKey;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

/*
 * An app that connects by signing in (issue 1880), as the standard has it:
 * it finds where to sign in, registers itself, sends its person to the
 * permission page, trades the code for a token, and renews it.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Queue::fake();
    ManageApiFixture::on(1000);
    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');
    $this->back = 'https://app.example/back';
    $this->verifier = str_repeat('v', 64);
    $this->register = fn (array $with = []): TestResponse => $this->postJson('/mcp/oauth/register', ['client_name' => 'My AI app', 'redirect_uris' => [$this->back], ...$with]);
    // The address the app opens in its person's browser.
    $this->asks = fn (string $app, array $with = []): string => '/mcp/oauth/authorize?'.http_build_query([
        'response_type' => 'code', 'client_id' => $app, 'redirect_uri' => $this->back, 'scope' => 'mcp:use', 'state' => 'st4te',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', ...$with,
    ]);
    $this->answer = function (string $app, string $answer, array $with = []): TestResponse {
        $page = $this->actingAs($this->admin)->get(($this->asks)($app))->assertOk();
        $token = $page->viewData('page')['props']['token'];

        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post('/mcp/oauth/'.$answer, ['auth_token' => $token, ...$with], ['X-Inertia' => 'true']);
    };
    $this->code = function (string $app, array $may = ['read']): string {
        ($this->answer)($app, 'allow', ['may' => $may])->assertRedirect(route('apps.answer'));
        $back = (string) session('teme.app_answered')['back'];
        parse_str((string) parse_url($back, PHP_URL_QUERY), $given);
        expect($back)->toStartWith($this->back)->and($given['state'])->toBe('st4te');

        return (string) $given['code'];
    };
    $this->trade = fn (string $app, string $code, array $with = []): TestResponse => $this->postJson('/mcp/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $app, 'redirect_uri' => $this->back, 'code' => $code, 'code_verifier' => $this->verifier, ...$with]);
    $this->tools = fn (string $token): TestResponse => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => 'Bearer '.$token]);
    // As a new request in another process has them: nothing kept from the one before.
    $this->fresh = function (): void {
        app()->forgetInstance(AuthorizationServer::class);
        app()->forgetInstance(ResourceServer::class);
        Route::getRoutes()->getByName('passport.token')?->flushController();
    };
});

it('tells an app without a token where to sign in', function (): void {
    $refused = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    preg_match('/resource_metadata="([^"]+)"/', (string) $refused->headers->get('WWW-Authenticate'), $where);

    $site = $this->getJson($where[1])->assertOk();
    expect($site->json('resource'))->toEndWith('/mcp');

    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
        ->assertJsonPath('issuer', $site->json('authorization_servers.0'))
        ->assertJsonPath('authorization_endpoint', url('/mcp/oauth/authorize'))
        ->assertJsonPath('token_endpoint', url('/mcp/oauth/token'))
        ->assertJsonPath('registration_endpoint', url('/mcp/oauth/register'))
        ->assertJsonPath('code_challenge_methods_supported', ['S256']);
});

it('connects an app that its person allowed, with what they ticked and no more', function (): void {
    $app = (string) ($this->register)()->assertCreated()->json('client_id');
    $token = ($this->trade)($app, ($this->code)($app, ['read']))->assertOk();
    $connection = ApiKey::query()->sole();

    // An hour, less the second the clock may tick in between.
    expect($token->json('expires_in'))->toBeBetween(3590, 3600)
        ->and($connection)->name->toBe('My AI app')->user_id->toBe($this->admin->id)->app_id->toBe($app)->token_hash->toBeNull()
        ->and($connection->abilities)->toBe(['site.read', 'content.read', 'media.read'])
        ->and(DB::table('security_events')->where('type', 'app.connected')->count())->toBe(1);

    $names = array_column(($this->tools)((string) $token->json('access_token'))->assertOk()->json('result.tools'), 'name');
    expect($names)->toContain('find_items', 'find_media')->not->toContain('create_item', 'trash_item')
        ->and($connection->refresh()->last_used_at)->not->toBeNull();

    // It is the site's MCP server that knows this token, not the scripts' addresses.
    $this->getJson('/api/manage/v1/me', ['Authorization' => 'Bearer '.$token->json('access_token')])->assertUnauthorized();
});

it('shows whose app asks, whom it works as and where the browser goes next', function (): void {
    $app = (string) ($this->register)(['client_name' => "My\u{202E} AI\n app"])->json('client_id');

    $this->actingAs($this->admin)->get(($this->asks)($app))->assertOk()->assertHeader('X-Frame-Options', 'DENY')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/allow-app')
            ->where('state', 'ask')->where('app', 'My AI app')->where('person', 'Rowan Hale')->where('goesTo', 'app.example')
            ->has('sets', 4)->has('groups', 5)->where('may', AppAccess::sets()[2]['may']));
});

it('lets nobody but an administrator connect one', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $this->get(($this->asks)($app))->assertRedirect(route('login'));

    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor)->get(($this->asks)($app))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'not-yours')->missing('token'));
    $this->actingAs($editor)->withSession(['authToken' => 'abc', 'teme.app_asking' => ['id' => $app, 'name' => 'My AI app', 'address' => ($this->asks)($app)], 'auth.password_confirmed_at' => now()->getTimestamp()])
        ->post('/mcp/oauth/allow', ['auth_token' => 'abc', 'may' => ['read']])->assertForbidden();

    expect(ApiKey::query()->count())->toBe(0);
});

it('asks for the password before it allows one', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $token = $this->actingAs($this->admin)->get(($this->asks)($app))->viewData('page')['props']['token'];

    $this->actingAs($this->admin)->post('/mcp/oauth/allow', ['auth_token' => $token, 'may' => ['read']], ['X-Inertia' => 'true', 'X-Teme-Ask-In-Place' => '1'])->assertStatus(423);
    expect(ApiKey::query()->count())->toBe(0);
});

it('sends the person back to the app when they don’t allow it', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    ($this->answer)($app, 'refuse')->assertRedirect(route('apps.answer'));
    $back = (string) session('teme.app_answered')['back'];

    expect($back)->toStartWith($this->back)->toContain('error=access_denied')->toContain('state=st4te')
        ->and(ApiKey::query()->count())->toBe(0);

    // The page sends the browser there once; opened again, it waits for a click.
    $page = fn (bool $go): TestResponse => $this->get(route('apps.answer'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/app-answered')
        ->where('app', 'My AI app')->where('may', null)->where('back', $back)->where('go', $go)->where('again', fn (string $again): bool => str_contains($again, $app)));
    $page(true);
    $page(false);
});

it('says on the sign-in page which app asks, and takes a no from someone who doesn’t sign in', function (): void {
    $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('asking', null));

    $app = (string) ($this->register)()->json('client_id');
    $this->get(($this->asks)($app))->assertRedirect(route('login'));
    $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('asking', 'My AI app'));

    $this->post(route('apps.decline'))->assertRedirect(route('apps.answer'));
    expect((string) session('teme.app_answered')['back'])->toStartWith($this->back)->toContain('error=access_denied')->toContain('state=st4te')
        ->and(session('url.intended'))->toBeNull();
    $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('asking', null));
    $this->post(route('apps.decline'))->assertRedirect(route('login'));
});

it('names no app on the sign-in page for a request that isn’t a good one, or while the switch is off', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $asking = fn (string $address): mixed => $this->withSession(['url.intended' => url($address)])->get(route('login'))->viewData('page')['props']['asking'];

    expect($asking(($this->asks)($app)))->toBe('My AI app')
        ->and($asking(($this->asks)($app, ['redirect_uri' => 'https://evil.example/back'])))->toBeNull()
        ->and($asking('/admin/settings'))->toBeNull();

    ManageApiFixture::off();
    expect($asking(($this->asks)($app)))->toBeNull();
});

it('refuses to allow nothing, and a page that is out of date', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    ($this->answer)($app, 'allow', ['may' => []])->assertSessionHasErrors('may');
    $this->actingAs($this->admin)->post('/mcp/oauth/allow', ['auth_token' => 'another', 'may' => ['read']])->assertSessionHasErrors('app');

    expect(ApiKey::query()->count())->toBe(0);
});

it('asks for the code’s own secret, and takes a code once', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    ($this->trade)($app, ($this->code)($app), ['code_verifier' => str_repeat('x', 64)])->assertStatus(400);

    $code = ($this->code)($app);
    ($this->trade)($app, $code)->assertOk();
    ($this->trade)($app, $code)->assertStatus(400);
    // An app must send one: it is what proves the code is its own.
    $this->actingAs($this->admin)->get(($this->asks)($app, ['code_challenge' => null, 'code_challenge_method' => null]))->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'unknown'));
});

it('renews a token once with each refresh token', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $first = ($this->trade)($app, ($this->code)($app))->assertOk();
    $renew = fn (string $token): TestResponse => $this->postJson('/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $app, 'refresh_token' => $token]);

    $second = $renew((string) $first->json('refresh_token'))->assertOk();
    ($this->tools)((string) $second->json('access_token'))->assertOk();
    $renew((string) $first->json('refresh_token'))->assertStatus(400);

    // One that has reached its end: the token's own clock isn't the test's, so it is made with no time left.
    $hour = Passport::tokensExpireIn();
    ($this->fresh)();

    try {
        Passport::tokensExpireIn(new DateInterval('PT0S'));
        $over = $renew((string) $second->json('refresh_token'))->assertOk();
    } finally {
        Passport::$tokensExpireIn = $hour;
        ($this->fresh)();
    }

    ($this->tools)((string) $over->json('access_token'))->assertUnauthorized();
    ($this->tools)((string) $renew((string) $over->json('refresh_token'))->assertOk()->json('access_token'))->assertOk();
});

it('stops an app at once when it is disconnected, and asks again when it comes back', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $token = ($this->trade)($app, ($this->code)($app))->assertOk();
    ($this->tools)((string) $token->json('access_token'))->assertOk();

    scElevated(fn () => app(RevokeApiKey::class)->execute(new RevokeApiKeyInput(ApiKey::query()->sole()->id, (string) $this->admin->id)));

    ($this->tools)((string) $token->json('access_token'))->assertUnauthorized();
    $this->postJson('/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $app, 'refresh_token' => $token->json('refresh_token')])->assertStatus(400);
    $this->actingAs($this->admin)->get(($this->asks)($app))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'ask'));
});

it('stops with its person: suspended, and never past what they may do', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $token = (string) ($this->trade)($app, ($this->code)($app, ['read', 'delete', 'trash']))->json('access_token');
    $draft = lifecycleDraft($this->admin, 'Kept');
    $this->admin->syncRoles([]);

    $answer = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'trash_item', 'arguments' => ['item' => (string) $draft->id]]], ['Authorization' => 'Bearer '.$token])->assertOk();
    expect($answer->json('result.isError'))->toBeTrue();

    $this->admin->forceFill(['suspended_at' => now()])->save();
    ($this->tools)($token)->assertUnauthorized();
});

it('changes what a connected app may do when it is allowed again, and names two apps apart', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    ($this->code)($app, ['read']);
    // Its first code was never traded, so it is asked again.
    ($this->code)($app, ['read', 'draft']);
    $other = (string) ($this->register)()->json('client_id');
    ($this->code)($other, ['read']);

    expect(ApiKey::query()->orderBy('created_at')->orderBy('id')->pluck('name')->all())->toBe(['My AI app', 'My AI app 2'])
        ->and(ApiKey::query()->where('app_id', $app)->sole()->abilities)->toContain('content.change')
        ->and(DB::table('security_events')->where('type', 'api_key.changed')->count())->toBe(1);
});

it('registers an app that is sent back somewhere safe only', function (string $address, bool $taken): void {
    ($this->register)(['redirect_uris' => [$address]])->assertStatus($taken ? 201 : 400);
    expect(Client::query()->count())->toBe($taken ? 1 : 0);
})->with([
    'a site' => ['https://app.example/back', true],
    'this computer' => ['http://127.0.0.1:8765/back', true],
    'this computer by name' => ['http://localhost/back', true],
    'an app on it' => ['com.example.app:/back', true],
    'an app’s own scheme' => ['example-app://sign-in/back', true],
    'a site without encryption' => ['http://app.example/back', false],
    'a script' => ['javascript:alert(1)', false],
    'a page in the address' => ['data:text/html,hello', false],
    'a password in it' => ['https://me:secret@app.example/back', false],
    'a line break' => ["https://app.example/\nback", false],
]);

it('doesn’t send anyone to an address the app didn’t register', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $this->actingAs($this->admin)->get(($this->asks)($app, ['redirect_uri' => 'https://evil.example/back']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'unknown'));
});

it('opens nothing while the switch is off', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $token = (string) ($this->trade)($app, ($this->code)($app))->json('access_token');
    ManageApiFixture::off();

    ($this->tools)($token)->assertNotFound();
    $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertNotFound();
    $this->getJson('/.well-known/oauth-authorization-server')->assertNotFound();
    ($this->register)()->assertNotFound();
    $this->postJson('/mcp/oauth/token')->assertNotFound();
    $this->actingAs($this->admin)->get(($this->asks)($app))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'off'));

    ManageApiFixture::on(1000);
    ($this->tools)($token)->assertOk();
});

it('forgets an app nobody allowed after a week, and keeps one that is connected', function (): void {
    ($this->register)()->assertCreated();
    $app = (string) ($this->register)()->json('client_id');
    $refresh = (string) ($this->trade)($app, ($this->code)($app))->json('refresh_token');

    $this->artisan('teme:apps:prune')->assertSuccessful();
    expect(Client::query()->count())->toBe(2);

    $this->travel(8)->days();
    $this->artisan('teme:apps:prune')->assertSuccessful();
    expect(Client::query()->pluck('id')->all())->toBe([$app]);
    $this->postJson('/mcp/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $app, 'refresh_token' => $refresh])->assertOk();
});

it('makes a new key pair when the site’s own key has changed, and a connected app signs in again without being asked', function (): void {
    $app = (string) ($this->register)()->json('client_id');
    $token = (string) ($this->trade)($app, ($this->code)($app))->assertOk()->json('access_token');
    $was = DB::table('app_signing_keys')->value('public_key');
    DB::table('app_signing_keys')->update(['private_key' => 'written with another key']);
    ($this->fresh)();
    ($this->tools)($token)->assertUnauthorized();

    $back = (string) $this->actingAs($this->admin)->get(($this->asks)($app))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($back, PHP_URL_QUERY), $given);
    ($this->tools)((string) ($this->trade)($app, (string) $given['code'])->assertOk()->json('access_token'))->assertOk();

    expect(DB::table('app_signing_keys')->value('public_key'))->not->toBe($was)->and(DB::table('app_signing_keys')->count())->toBe(1)
        ->and(ApiKey::query()->count())->toBe(1);
});

it('has a tick for every ability, and gives back the ticks it was made from', function (): void {
    foreach (AppAccess::sets() as $set) {
        expect(AppAccess::ticksOf(AppAccess::abilitiesOf($set['may'])))->toEqualCanonicalizing($set['may']);
    }

    expect(AppAccess::abilitiesOf(AppAccess::sets()[3]['may']))->toBe(ApiAbility::values())
        ->and(AppAccess::abilitiesOf(['read', 'everything', 7]))->toBe(['site.read', 'content.read', 'media.read']);
});
