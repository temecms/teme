<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountProvider;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\Doors\PluginConnectedAccounts;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginWords;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Teme\Contracts\Accounts\AccountRef;
use Teme\Contracts\Accounts\AccountRefused;
use Teme\Contracts\Accounts\ConnectedAccounts;
use Teme\Contracts\Accounts\OutboundRequest;
use Teme\Contracts\Http\HostRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    resolveHostsPublicly();
    setAppKeys();

    // A plugin that posts to Mastodon: a copy of a fixture with the capability and the declaration.
    $this->poster = function (array $accounts = [['provider' => 'mastodon', 'scopes' => ['write:statuses'], 'why' => 'Posts each new article']]): void {
        PluginFixtures::use(PluginFixtures::copy('hello', [
            'capabilities' => ['content.read', 'accounts.use'],
            'contributes' => ['accounts' => $accounts],
        ]));
        $manifest = app(PluginRegistry::class)->all()['tests/hello']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/hello', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    };
    $this->door = fn (): ConnectedAccounts => app(PluginDoors::class)->for('tests/hello', 'hello', ['content.read', 'accounts.use'], [])[ConnectedAccounts::class];
});

afterEach(fn () => PluginFixtures::forget());

it('offers the door only to a plugin granted accounts.use that declares uses', function (): void {
    ($this->poster)();
    $doors = app(PluginDoors::class);

    expect(($this->door)())->toBeInstanceOf(PluginConnectedAccounts::class)
        ->and($doors->for('tests/hello', 'hello', ['content.read'], []))->not->toHaveKey(ConnectedAccounts::class);
});

it('lists the accounts as opaque references that hold no key', function (): void {
    ($this->poster)();
    $account = makeAccount(['token' => 'access-secret', 'refresh_token' => 'refresh-secret']);
    makeAccount(['handle' => '@gone@mastodon.social', 'state' => 'revoked', 'token' => null]);

    $refs = ($this->door)()->list('mastodon');

    expect($refs)->toHaveCount(1)
        ->and($refs[0])->toBeInstanceOf(AccountRef::class)
        ->and($refs[0]->id)->toBe($account->id)
        ->and(array_keys(get_object_vars($refs[0])))->toBe(['id', 'provider', 'label', 'handle', 'state'])
        ->and(json_encode($refs))->not->toContain('access-secret')->not->toContain('refresh-secret');
});

it('refuses a provider or an account the plugin did not declare', function (): void {
    ($this->poster)();
    $other = makeAccount(['provider' => 'other-social', 'handle' => '@x@other.example', 'server' => null]);

    expect(fn () => ($this->door)()->list('other-social'))->toThrow(AccountRefused::class)
        ->and(fn () => ($this->door)()->send($other->id, OutboundRequest::get('/x')))->toThrow(AccountRefused::class)
        ->and(fn () => ($this->door)()->send('01HZZZZZZZZZZZZZZZZZZZZZZZ', OutboundRequest::get('/x')))->toThrow(AccountRefused::class);

    Http::fake();
    Http::assertNothingSent();
});

it('signs the request with the account’s key and sends it only to the account’s own server', function (): void {
    ($this->poster)();
    $account = makeAccount();
    Http::fake(['https://mastodon.social/api/v1/statuses' => Http::response(['id' => '1'], 200)]);

    $answer = ($this->door)()->send($account->id, OutboundRequest::postJson('/api/v1/statuses', ['status' => 'Hello']));

    expect($answer->status)->toBe(200)
        ->and($answer->json())->toBe(['id' => '1'])
        ->and($account->fresh()->last_used_at)->not->toBeNull();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses'
        && $request->header('Authorization') === ['Bearer access-1']
        && $request->body() === '{"status":"Hello"}');
});

it('refuses a request that names a host, a key header or a path that leaves the account’s server', function (): void {
    expect(fn () => OutboundRequest::get('https://evil.example/x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => OutboundRequest::get('//evil.example/x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => OutboundRequest::get('/x', ['Authorization' => 'Bearer mine']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new OutboundRequest('DELETE', '/x'))->toThrow(InvalidArgumentException::class);
});

it('marks the account as needing sign-in again when the service refuses its key and it cannot be renewed', function (): void {
    ($this->poster)();
    $account = makeAccount();
    Http::fake(['https://mastodon.social/api/v1/statuses' => Http::response('', 401)]);

    expect(fn () => ($this->door)()->send($account->id, OutboundRequest::get('/api/v1/statuses')))->toThrow(AccountRefused::class)
        ->and($account->fresh()->state)->toBe('reconnect')
        ->and(fn () => ($this->door)()->send($account->id, OutboundRequest::get('/api/v1/statuses')))->toThrow(AccountRefused::class);
});

it('renews the keys once when the service answers 401 and sends the request again', function (): void {
    app()->instance(AccountProviders::class, new readonly class(app(PluginRegistry::class)) extends AccountProviders
    {
        public function all(): array
        {
            return ['mastodon' => new AccountProvider('mastodon', 'Mastodon', 'oauth2', '/oauth/authorize', '/oauth/token', ['write:statuses'], refresh: true, serverField: true, registration: 'dynamic', registrationUrl: '/api/v1/apps')];
        }
    });
    ($this->poster)();
    $account = makeAccount(['token' => 'stale', 'refresh_token' => 'refresh-1']);
    Http::fake([
        'https://mastodon.social/oauth/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'refresh-2', 'expires_in' => 3600], 200),
        'https://mastodon.social/api/v1/statuses' => Http::sequence()->push('', 401)->push(['ok' => true], 200),
    ]);

    $answer = ($this->door)()->send($account->id, OutboundRequest::get('/api/v1/statuses'));

    expect($answer->status)->toBe(200)
        ->and($account->fresh()->token)->toBe('fresh')
        ->and($account->fresh()->state)->toBe('connected');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses' && $request->header('Authorization') === ['Bearer fresh']);
});

it('refuses an account that was disconnected or waits for its person to sign in again, sending nothing', function (): void {
    ($this->poster)();
    $revoked = makeAccount(['handle' => '@a@mastodon.social', 'state' => 'revoked', 'token' => null]);
    $waiting = makeAccount(['handle' => '@b@mastodon.social', 'state' => 'reconnect']);
    Http::fake();

    expect(fn () => ($this->door)()->send($revoked->id, OutboundRequest::get('/x')))->toThrow(AccountRefused::class)
        ->and(fn () => ($this->door)()->send($waiting->id, OutboundRequest::get('/x')))->toThrow(AccountRefused::class);

    Http::assertNothingSent();
});

it('never refuses the outbound checks: a server that points at a private address is not reached', function (): void {
    app()->bind(HostResolver::class, fn () => new class implements HostResolver
    {
        public function addresses(string $host): array
        {
            return ['10.0.0.5'];
        }
    });
    ($this->poster)();
    $account = makeAccount();
    Http::fake();

    expect(fn () => ($this->door)()->send($account->id, OutboundRequest::get('/x')))->toThrow(HostRefused::class);

    Http::assertNothingSent();
});

it('words the consent with the providers it names, and asks again for a provider added in an update', function (): void {
    $before = new Manifest(['capabilities' => ['accounts.use'], 'contributes' => ['accounts' => [['provider' => 'mastodon', 'why' => 'Posts']]]]);
    $after = new Manifest(['capabilities' => ['accounts.use'], 'contributes' => ['accounts' => [['provider' => 'mastodon', 'why' => 'Posts'], ['provider' => 'other-social', 'why' => 'Shares']]]]);
    $consent = ['capabilities' => ['accounts.use'], 'accounts' => ['mastodon']];

    expect(PluginWords::capability('accounts.use', accounts: ['Mastodon']))->toBe('Use the site’s connected Mastodon accounts, without ever seeing their keys')
        ->and(Consent::accountsAdded($consent, $before))->toBe([])
        ->and(Consent::accountsAdded($consent, $after))->toBe(['other-social'])
        ->and(Consent::added($consent, $after)['accounts'] ?? [])->toBe(['other-social']);
});

it('leaves the account connected when the service can’t be reached to renew its key (issue 1489)', function (): void {
    app()->instance(AccountProviders::class, new readonly class(app(PluginRegistry::class)) extends AccountProviders
    {
        public function all(): array
        {
            return ['mastodon' => new AccountProvider('mastodon', 'Mastodon', 'oauth2', '/oauth/authorize', '/oauth/token', ['write:statuses'], refresh: true, serverField: true, registration: 'dynamic', registrationUrl: '/api/v1/apps')];
        }
    });
    ($this->poster)();
    $expired = makeAccount(['token' => 'stale', 'refresh_token' => 'refresh-1', 'expires_at' => now()->subMinute()]);
    Http::fake([
        'https://mastodon.social/oauth/token' => Http::response('', 503),
        'https://mastodon.social/api/v1/statuses' => fn ($request) => Http::response('', $request->header('Authorization') === ['Bearer lasts'] ? 200 : 401),
    ]);

    expect(fn () => ($this->door)()->send($expired->id, OutboundRequest::get('/api/v1/statuses')))->toThrow(AccountRefused::class, 'Try again later')
        ->and($expired->fresh()->state)->toBe('connected');

    // About to expire, its key still works until then.
    $lasts = makeAccount(['handle' => '@b@mastodon.social', 'token' => 'lasts', 'refresh_token' => 'refresh-2', 'expires_at' => now()->addSeconds(20)]);
    expect(($this->door)()->send($lasts->id, OutboundRequest::get('/api/v1/statuses'))->status)->toBe(200);
});
