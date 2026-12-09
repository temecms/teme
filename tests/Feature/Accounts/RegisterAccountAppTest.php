<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\Models\AccountAppRegistration;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\ForgetAccountApp;
use App\Domain\Accounts\Operations\Input\ForgetAccountAppInput;
use App\Domain\Accounts\Operations\Input\RegisterAccountAppInput;
use App\Domain\Accounts\Operations\RegisterAccountApp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->writer = User::factory()->create()->assignRole('editor');
    resolveHostsPublicly();

    // Any Mastodon server: registers an app with an id of its own, so servers are told apart.
    $this->registrations = [];
    Http::swap(new Factory);
    Http::fake([
        'https://*/api/v1/apps' => function (Request $request) {
            $this->registrations[] = $request;
            $host = parse_url($request->url(), PHP_URL_HOST);

            return Http::response(['client_id' => 'id-'.$host, 'client_secret' => 'secret-'.$host], 200);
        },
        'https://*/oauth/token' => Http::response(['access_token' => 'access-new'], 200),
        'https://*/api/v1/accounts/verify_credentials' => Http::response(['acct' => 'ledger', 'display_name' => 'Ledger'], 200),
    ]);
});

function connectTo(string $server): void
{
    test()->actingAs(test()->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => $server]);
}

it('registers Teme’s app on the first connect to a server, with the site’s own words, and signs in with it', function (): void {
    connectTo('mastodon.social');

    $sent = $this->registrations[0];
    expect($this->registrations)->toHaveCount(1)
        ->and($sent['redirect_uris'])->toBe(route('settings.accounts.callback'))
        ->and($sent['scopes'])->toBe('read:accounts write:statuses write:media')
        ->and($sent['client_name'])->not->toBe('')
        ->and(AccountAppRegistration::query()->where('server', 'mastodon.social')->value('client_id'))->toBe('id-mastodon.social');
});

it('reuses the registration for a second connect to the same server, and registers again on a different one', function (): void {
    connectTo('mastodon.social');
    connectTo('mastodon.social');

    expect($this->registrations)->toHaveCount(1);

    connectTo('fosstodon.org');

    expect($this->registrations)->toHaveCount(2)
        ->and(AccountAppRegistration::query()->orderBy('server')->pluck('client_id', 'server')->all())->toBe(['fosstodon.org' => 'id-fosstodon.org', 'mastodon.social' => 'id-mastodon.social']);
});

it('keeps each server’s secret encrypted, and signs in with that server’s own client id', function (): void {
    $response = $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'fosstodon.org']);

    expect(DB::table('account_app_registrations')->value('client_secret'))->not->toContain('secret-fosstodon.org')
        ->and(AccountAppRegistration::query()->first()->client_secret)->toBe('secret-fosstodon.org')
        ->and($response->headers->get('X-Inertia-Location') ?? $response->headers->get('Location'))->toContain('https://fosstodon.org/oauth/authorize')->toContain('client_id=id-fosstodon.org')->not->toContain('secret-');
});

it('registers nothing, and starts no sign-in, when the server refuses', function (): void {
    Http::swap(new Factory);
    Http::fake(['https://*/api/v1/apps' => Http::response('nope', 500)]);

    $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'mastodon.social'])
        ->assertSessionHasErrors('provider');

    expect(AccountAppRegistration::query()->count())->toBe(0)
        ->and(session(AccountAuthorizations::SESSION_KEY))->toBeNull();
});

it('registers nothing when the person may not manage accounts', function (): void {
    $input = new RegisterAccountAppInput('mastodon', 'mastodon.social', 'Teme', 'https://x.test/cb', 'https://x.test', (string) $this->writer->id);

    expect(fn () => app(RegisterAccountApp::class)->execute($input))->toThrow(AuthorizationException::class)
        ->and($this->registrations)->toBeEmpty()
        ->and(AccountAppRegistration::query()->count())->toBe(0);
});

it('registers again after a server says it does not know the app', function (): void {
    setAppKeys('mastodon', 'stale-id', 'stale-secret');
    Http::swap(new Factory);
    $this->registrations = [];
    Http::fake([
        'https://*/api/v1/apps' => function (Request $request) {
            $this->registrations[] = $request;

            return Http::response(['client_id' => 'fresh-id', 'client_secret' => 'fresh-secret'], 200);
        },
        'https://*/oauth/token' => Http::response(['error' => 'invalid_client'], 401),
    ]);
    connectTo('mastodon.social');
    $state = session(AccountAuthorizations::SESSION_KEY)['state'];

    expect($this->registrations)->toBeEmpty();

    $this->get(route('settings.accounts.callback', ['code' => 'abc', 'state' => $state]))->assertRedirect(route('settings.accounts'));

    expect(AccountAppRegistration::query()->count())->toBe(0)
        ->and(ConnectedAccount::query()->count())->toBe(0);

    connectTo('mastodon.social');

    expect($this->registrations)->toHaveCount(1)
        ->and(AccountAppRegistration::query()->value('client_id'))->toBe('fresh-id');
});

it('forgets a registration only while no account on that server uses it', function (): void {
    setAppKeys();
    $account = makeAccount();

    $this->actingAs($this->admin)->delete(route('settings.accounts.forget', ['mastodon', 'mastodon.social']))->assertRedirect(route('settings.accounts'));

    expect(AccountAppRegistration::query()->count())->toBe(1);

    $account->forceFill(['state' => 'revoked', 'token' => null])->save();
    $this->actingAs($this->admin)->delete(route('settings.accounts.forget', ['mastodon', 'mastodon.social']))->assertRedirect(route('settings.accounts'));

    expect(AccountAppRegistration::query()->count())->toBe(0);
});

it('forgets nothing when the person may not manage accounts', function (): void {
    setAppKeys();

    expect(fn () => app(ForgetAccountApp::class)->execute(new ForgetAccountAppInput('mastodon', 'mastodon.social', (string) $this->writer->id)))->toThrow(AuthorizationException::class)
        ->and(AccountAppRegistration::query()->count())->toBe(1);
});

it('lists the registered servers on the page, never an id or a secret', function (): void {
    setAppKeys('mastodon', 'id-visible-no', 'secret-visible-no');
    makeAccount();

    $this->actingAs($this->admin)->get(route('settings.accounts'))
        ->assertOk()
        ->assertDontSee('id-visible-no')->assertDontSee('secret-visible-no')
        ->assertInertia(fn (Assert $page) => $page
            ->where('registrations.0.server', 'mastodon.social')
            ->where('registrations.0.inUse', true));
});
