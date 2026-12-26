<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountProvider;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\RenewAccountTokensInput;
use App\Domain\Accounts\Operations\RenewAccountTokens;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Teme\Contracts\Accounts\AccountReconnectNeeded;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    resolveHostsPublicly();
    // Mastodon's keys do not expire; an account of a provider that renews is declared for the test.
    app()->instance(AccountProviders::class, new readonly class(app(PluginRegistry::class)) extends AccountProviders
    {
        public function all(): array
        {
            return ['mastodon' => new AccountProvider('mastodon', 'Mastodon', 'oauth2', '/oauth/authorize', '/oauth/token', ['read:accounts'], refresh: true, serverField: true, registration: 'dynamic', registrationUrl: '/api/v1/apps')];
        }
    });
    setAppKeys();
});

it('renews the keys of an account that is about to expire, as the operator', function (): void {
    $account = makeAccount(['token' => 'old', 'refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake(['https://mastodon.social/oauth/token' => Http::response(['access_token' => 'new', 'refresh_token' => 'refresh-new', 'expires_in' => 7200], 200)]);
    app()->instance(Elevation::class, new OperatorElevation);

    $outcome = app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id));

    expect($outcome)->toBe('renewed')
        ->and($account->fresh()->token)->toBe('new')
        ->and($account->fresh()->refresh_token)->toBe('refresh-new')
        ->and($account->fresh()->expires_at->isFuture())->toBeTrue()
        ->and($account->fresh()->state)->toBe('connected');

    Http::assertSent(fn ($request): bool => $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'refresh-old');
});

it('marks the account as needing sign-in again when the service refuses the renewal, and tells the plugins', function (): void {
    $account = makeAccount(['refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake(['https://mastodon.social/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    app()->instance(Elevation::class, new OperatorElevation);
    $heard = [];
    app(HookDispatcher::class)->subscriber('acme/poster', ['accounts.use'])->on(AccountReconnectNeeded::class, function (AccountReconnectNeeded $hook) use (&$heard): void {
        $heard[] = $hook->accountId;
    });

    $outcome = app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id));

    expect($outcome)->toBe('reconnect')
        ->and($account->fresh()->state)->toBe('reconnect')
        ->and($heard)->toBe([$account->id]);
});

it('leaves the account alone when the service is down, to be tried at the next run', function (): void {
    $account = makeAccount(['refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake(['https://mastodon.social/oauth/token' => Http::response('', 503)]);
    app()->instance(Elevation::class, new OperatorElevation);

    expect(app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id)))->toBe('unreachable')
        ->and($account->fresh()->state)->toBe('connected')
        ->and($account->fresh()->token)->toBe('access-1');
});

it('writes nothing and asks nothing of the service when no operator or refused request asks', function (): void {
    $account = makeAccount(['refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake();

    // Not the operator, and no plugin whose request was refused.
    expect(fn () => app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id)))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id, pluginCode: 'poster')))->toThrow(AuthorizationException::class)
        ->and($account->fresh()->token)->toBe('access-1')
        ->and($account->fresh()->state)->toBe('connected');

    Http::assertNothingSent();
});

it('marks an account that cannot be renewed as needing sign-in again once the service has refused its key', function (): void {
    $account = makeAccount();

    $outcome = app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id, pluginCode: 'poster', rejected: true));

    expect($outcome)->toBe('reconnect')
        ->and(ConnectedAccount::query()->find($account->id)->state)->toBe('reconnect');
});

it('does nothing for an account that is not working', function (): void {
    $account = makeAccount(['state' => 'revoked', 'token' => null]);
    app()->instance(Elevation::class, new OperatorElevation);

    expect(app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id)))->toBe('skipped');
});

it('renews nothing on a copy of the site, asking nothing of the service, so the real site keeps its keys (issue 1224)', function (): void {
    $account = makeAccount(['token' => 'old', 'refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake();
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);
    app()->instance(Elevation::class, new OperatorElevation);

    $outcome = app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id));

    expect($outcome)->toBe('skipped')
        ->and($account->fresh()->refresh_token)->toBe('refresh-old')
        ->and($account->fresh()->state)->toBe('connected');

    Http::assertNothingSent();
});

it('tries again later when the service is too slow or asked too often (issue 1583)', function (int $status): void {
    $account = makeAccount(['refresh_token' => 'refresh-old', 'expires_at' => now()->addMinutes(5)]);
    Http::fake(['https://mastodon.social/oauth/token' => Http::response('', $status)]);
    app()->instance(Elevation::class, new OperatorElevation);

    expect(app(RenewAccountTokens::class)->execute(new RenewAccountTokensInput($account->id)))->toBe('unreachable')
        ->and($account->fresh()->state)->toBe('connected');
})->with([408, 429]);
