<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\DeclaredAccountProviders;
use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\ConnectAccount;
use App\Domain\Accounts\Operations\Input\ConnectAccountInput;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    resolveHostsPublicly();

    $this->provider = [
        'key' => 'example-social',
        'name' => 'Example Social',
        'signIn' => 'oauth2-pkce',
        'authorizeUrl' => 'https://social.example.com/authorize',
        'tokenUrl' => 'https://social.example.com/token',
        'scopes' => ['post'],
        'refresh' => true,
        'apiBase' => 'https://api.social.example.com',
        'profile' => ['url' => 'https://api.social.example.com/me', 'label' => '{name}', 'handle' => '@{username}'],
    ];

    // A plugin copy with these manifest keys, and what registering it makes of it.
    $this->copy = function (array $manifest): array {
        PluginFixtures::use(PluginFixtures::copy('hello', $manifest));
        $found = app(PluginRegistry::class)->all()['tests/hello'];

        return [$found, $found->problems];
    };
    $this->enable = function (): void {
        $manifest = app(PluginRegistry::class)->all()['tests/hello']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/hello', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    };
});

afterEach(fn () => PluginFixtures::forget());

it('accepts a plugin that declares a provider and its use of accounts', function (): void {
    [$found, $problems] = ($this->copy)(['capabilities' => ['accounts.use'], 'hooks' => [], 'contributes' => ['accountProviders' => [$this->provider], 'accounts' => [['provider' => 'example-social', 'scopes' => ['post'], 'why' => 'Shares new articles']]]]);

    expect($problems)->toBe([])
        ->and(DeclaredAccounts::of($found->manifest))->toBe(['example-social' => ['scopes' => ['post'], 'why' => 'Shares new articles']])
        ->and(DeclaredAccountProviders::of($found->manifest)[0]->name)->toBe('Example Social');
});

it('refuses a use of accounts from a plugin that does not ask for accounts.use', function (): void {
    [, $problems] = ($this->copy)(['capabilities' => ['content.read'], 'contributes' => ['accounts' => [['provider' => 'mastodon', 'why' => 'Posts']]]]);

    expect(implode(' ', $problems))->toContain('accounts.use');
});

it('refuses providers that are badly declared', function (array $change): void {
    [, $problems] = ($this->copy)(['capabilities' => ['content.read'], 'contributes' => ['accountProviders' => [[...$this->provider, ...$change]]]]);

    expect($problems)->not->toBe([]);
})->with([
    'a key Teme has' => [['key' => 'mastodon']],
    'plain http' => [['authorizeUrl' => 'http://social.example.com/authorize']],
    'a private-looking address' => [['tokenUrl' => 'https://127.0.0.1/token']],
    'a port' => [['tokenUrl' => 'https://social.example.com:8443/token']],
    'no apiBase and no server' => [['apiBase' => null]],
    'a path where an address is needed' => [['authorizeUrl' => '/authorize']],
    'an unknown sign-in' => [['signIn' => 'password']],
    'a pasted token, which has no screen yet' => [['signIn' => 'token']],
]);

it('refuses a use that says nothing of why or repeats a provider', function (): void {
    expect(DeclaredAccounts::errors([['provider' => 'mastodon']]))->not->toBe([])
        ->and(DeclaredAccounts::errors([['provider' => 'mastodon', 'why' => 'a'], ['provider' => 'mastodon', 'why' => 'b']]))->not->toBe([])
        ->and(DeclaredAccounts::errors([]))->not->toBe([]);
});

it('has an enabled plugin’s provider alongside Teme’s, and not a disabled plugin’s', function (): void {
    ($this->copy)(['capabilities' => ['accounts.use'], 'hooks' => [], 'contributes' => ['accountProviders' => [$this->provider]]]);

    expect(array_keys(app(AccountProviders::class)->all()))->toBe(['mastodon']);

    ($this->enable)();

    expect(array_keys(app(AccountProviders::class)->all()))->toBe(['mastodon', 'example-social']);
});

it('signs in with a proof key: the challenge goes to the service, the verifier only in the exchange', function (): void {
    ($this->copy)(['capabilities' => ['accounts.use'], 'hooks' => [], 'contributes' => ['accountProviders' => [$this->provider]]]);
    ($this->enable)();
    setAppKeys('example-social', 'app-id', '');
    $admin = User::factory()->create()->assignRole('administrator');
    $session = app('session.store');

    $address = app(AccountAuthorizations::class)->begin($session, 'example-social', null, null, 'https://site.test/cb');
    parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
    $pending = $session->get(AccountAuthorizations::SESSION_KEY);

    expect($address)->toStartWith('https://social.example.com/authorize?')
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['code_challenge'])->toBe(rtrim(strtr(base64_encode(hash('sha256', $pending['verifier'], true)), '+/', '-_'), '='))
        ->and($address)->not->toContain($pending['verifier']);

    Http::fake([
        'https://social.example.com/token' => Http::response(['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_in' => 3600], 200),
        'https://api.social.example.com/me' => Http::response(['name' => 'Harbour News', 'username' => 'harbour'], 200),
    ]);

    $taken = app(AccountAuthorizations::class)->take($session);
    $account = app(ConnectAccount::class)->execute(new ConnectAccountInput('the-code', $taken['state'], $taken, 'https://site.test/cb', (string) $admin->id));

    expect($account->handle)->toBe('@harbour')
        ->and($account->label)->toBe('Harbour News')
        ->and($account->refresh_token)->toBe('ref')
        ->and($account->expires_at->isFuture())->toBeTrue()
        ->and(app(AccountAuthorizations::class)->take($session))->toBeNull();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://social.example.com/token'
        && $request['code_verifier'] === $pending['verifier']
        && ! isset($request['client_secret']));
});

it('turns a server into a bare host name, and refuses anything else', function (): void {
    expect(AccountAuthorizations::cleanServer(' https://Mastodon.Social/ '))->toBe('mastodon.social');

    foreach (['', 'localhost', '10.0.0.1', 'mastodon.social/evil', 'a b.example', '*.example.com'] as $bad) {
        expect(fn () => AccountAuthorizations::cleanServer($bad))->toThrow(ValidationException::class);
    }
});

it('keeps accounts of a plugin’s provider apart from Teme’s by provider key', function (): void {
    makeAccount();
    makeAccount(['provider' => 'example-social', 'handle' => '@harbour', 'server' => null]);

    expect(ConnectedAccount::query()->where('provider', 'example-social')->count())->toBe(1);
});

it('accepts dynamic registration only with an address to register at', function (): void {
    $dynamic = [...$this->provider, 'registration' => 'dynamic', 'registrationUrl' => 'https://social.example.com/register'];

    expect(DeclaredAccountProviders::errors([$dynamic]))->toBe([])
        ->and(DeclaredAccountProviders::errors([[...$this->provider, 'registration' => 'dynamic']]))->not->toBe([])
        ->and(DeclaredAccountProviders::errors([[...$this->provider, 'registrationUrl' => 'https://social.example.com/register']]))->not->toBe([])
        ->and(DeclaredAccountProviders::errors([[...$this->provider, 'registration' => 'sometimes']]))->not->toBe([]);
});
