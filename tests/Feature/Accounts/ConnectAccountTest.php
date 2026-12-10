<?php

declare(strict_types=1);

use App\Domain\Accounts\Models\AccountAppKey;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\ConnectAccount;
use App\Domain\Accounts\Operations\DisconnectAccount;
use App\Domain\Accounts\Operations\Input\ConnectAccountInput;
use App\Domain\Accounts\Operations\Input\DisconnectAccountInput;
use App\Domain\Accounts\Operations\Input\ReconnectAccountInput;
use App\Domain\Accounts\Operations\Input\SaveAccountAppKeysInput;
use App\Domain\Accounts\Operations\ReconnectAccount;
use App\Domain\Accounts\Operations\SaveAccountAppKeys;
use App\Domain\Hooks\HookDispatcher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Accounts\AccountRemoved;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->writer = User::factory()->create()->assignRole('author');
    $this->withElevation();
    resolveHostsPublicly();
    setAppKeys();
    fakeMastodon();
});

/**
 * The callback's input as the controller builds it.
 */
function callback(?User $actor = null, ?array $pending = null, string $state = 'state-abc', ?string $code = 'the-code'): ConnectAccountInput
{
    return new ConnectAccountInput($code, $state, $pending ?? pendingSignIn(), 'https://site.test/admin/settings/connected_accounts/callback', (string) ($actor ?? test()->admin)->id);
}

it('connects an account from a good callback, naming it from the service and keeping its keys encrypted', function (): void {
    $account = app(ConnectAccount::class)->execute(callback());

    $row = DB::table('connected_accounts')->first();

    expect($account->handle)->toBe('@gardencityledger@mastodon.social')
        ->and($account->label)->toBe('Garden City Ledger')
        ->and($account->state)->toBe('connected')
        ->and((int) $row->connected_by)->toBe($this->admin->id)
        ->and($row->token)->not->toContain('access-new')
        ->and($account->fresh()->token)->toBe('access-new');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://mastodon.social/oauth/token'
        && $request['code'] === 'the-code'
        && $request['client_id'] === 'client-id'
        && $request['grant_type'] === 'authorization_code');
});

it('refuses a callback whose state is not the one the session was waiting for, and writes nothing', function (): void {
    expect(fn () => app(ConnectAccount::class)->execute(callback(state: 'someone-elses-state')))->toThrow(ValidationException::class)
        ->and(DB::table('connected_accounts')->count())->toBe(0);

    Http::assertNothingSent();
});

it('refuses a callback when nothing was pending or the sign-in is too old', function (): void {
    expect(fn () => app(ConnectAccount::class)->execute(new ConnectAccountInput('c', 'state-abc', null, 'https://site.test/cb', (string) $this->admin->id)))->toThrow(ValidationException::class);

    $old = [...pendingSignIn(), 'at' => time() - 3600];

    expect(fn () => app(ConnectAccount::class)->execute(callback(pending: $old)))->toThrow(ValidationException::class)
        ->and(DB::table('connected_accounts')->count())->toBe(0);
});

it('refuses a callback the service did not accept, writing nothing', function (): void {
    fakeMastodon(tokenStatus: 400);

    expect(fn () => app(ConnectAccount::class)->execute(callback()))->toThrow(ValidationException::class)
        ->and(DB::table('connected_accounts')->count())->toBe(0);
});

it('does not double an account connected again under the same handle', function (): void {
    app(ConnectAccount::class)->execute(callback());
    app(ConnectAccount::class)->execute(callback());

    expect(DB::table('connected_accounts')->count())->toBe(1);
});

it('writes nothing and asks the service nothing when the person may not manage accounts', function (): void {
    expect(fn () => app(ConnectAccount::class)->execute(callback($this->writer)))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ConnectAccount::class)->execute(new ConnectAccountInput('c', 'state-abc', pendingSignIn(), 'https://site.test/cb', null)))->toThrow(AuthorizationException::class)
        ->and(DB::table('connected_accounts')->count())->toBe(0);

    Http::assertNothingSent();
});

it('reconnects the same account with new keys and refuses a different one', function (): void {
    $account = makeAccount(['state' => 'reconnect', 'token' => 'access-old']);

    $input = new ReconnectAccountInput('the-code', 'state-abc', pendingSignIn($account->id), 'https://site.test/cb', (string) $this->admin->id);
    app(ReconnectAccount::class)->execute($input);

    expect($account->fresh()->state)->toBe('connected')
        ->and($account->fresh()->token)->toBe('access-new');

    fakeMastodon(acct: 'someoneelse', token: 'access-other');
    $other = new ReconnectAccountInput('the-code', 'state-abc', pendingSignIn($account->id), 'https://site.test/cb', (string) $this->admin->id);

    expect(fn () => app(ReconnectAccount::class)->execute($other))->toThrow(ValidationException::class)
        ->and($account->fresh()->token)->toBe('access-new');
});

it('writes nothing when the person who reconnects may not', function (): void {
    $account = makeAccount(['state' => 'reconnect', 'token' => 'access-old']);

    $input = new ReconnectAccountInput('the-code', 'state-abc', pendingSignIn($account->id), 'https://site.test/cb', (string) $this->writer->id);

    expect(fn () => app(ReconnectAccount::class)->execute($input))->toThrow(AuthorizationException::class)
        ->and($account->fresh()->state)->toBe('reconnect')
        ->and($account->fresh()->token)->toBe('access-old');
});

it('disconnects an account, deleting its keys, and tells the plugins after the commit', function (): void {
    $account = makeAccount(['refresh_token' => 'refresh-1', 'expires_at' => now()->addHour()]);
    $heard = [];
    app(HookDispatcher::class)->subscriber('acme/poster', ['accounts.use'])->on(AccountRemoved::class, function (AccountRemoved $hook) use (&$heard): void {
        $heard[] = [$hook->provider, $hook->accountId];
    });

    app(DisconnectAccount::class)->execute(new DisconnectAccountInput($account->id, (string) $this->admin->id));

    $row = DB::table('connected_accounts')->first();

    expect($row->state)->toBe('revoked')
        ->and($row->token)->toBeNull()
        ->and($row->refresh_token)->toBeNull()
        ->and($heard)->toBe([['mastodon', $account->id]]);
});

it('writes nothing when the person who disconnects may not', function (): void {
    $account = makeAccount();

    expect(fn () => app(DisconnectAccount::class)->execute(new DisconnectAccountInput($account->id, (string) $this->writer->id)))->toThrow(AuthorizationException::class)
        ->and($account->fresh()->state)->toBe('connected')
        ->and($account->fresh()->token)->toBe('access-1');
});

it('keeps the site’s app keys with the secret encrypted, keeping the old secret when none is sent', function (): void {
    useKeysProvider();
    DB::table('account_app_keys')->delete();

    app(SaveAccountAppKeys::class)->execute(new SaveAccountAppKeysInput('example-social', 'id-1', 'secret-1', (string) $this->admin->id));
    $row = DB::table('account_app_keys')->first();

    expect($row->client_id)->toBe('id-1')
        ->and($row->client_secret)->not->toContain('secret-1');

    app(SaveAccountAppKeys::class)->execute(new SaveAccountAppKeysInput('example-social', 'id-2', null, (string) $this->admin->id));

    expect(DB::table('account_app_keys')->value('client_id'))->toBe('id-2')
        ->and(AccountAppKey::query()->find('example-social')->client_secret)->toBe('secret-1');
});

it('writes no app keys when the person may not, or the provider is unknown', function (): void {
    useKeysProvider();
    DB::table('account_app_keys')->delete();

    expect(fn () => app(SaveAccountAppKeys::class)->execute(new SaveAccountAppKeysInput('example-social', 'id-1', 's', (string) $this->writer->id)))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveAccountAppKeys::class)->execute(new SaveAccountAppKeysInput('mastodon', 'id-1', 's', (string) $this->admin->id)))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveAccountAppKeys::class)->execute(new SaveAccountAppKeysInput('nowhere', 'id-1', 's', (string) $this->admin->id)))->toThrow(ValidationException::class)
        ->and(DB::table('account_app_keys')->count())->toBe(0);
});

it('keeps the table from holding an account in a state Teme does not know', function (): void {
    expect(fn () => DB::transaction(fn () => DB::table('connected_accounts')->insert(['id' => (string) Str::ulid(), 'provider' => 'mastodon', 'label' => 'x', 'handle' => 'x', 'state' => 'odd', 'connected_at' => now(), 'created_at' => now(), 'updated_at' => now()])))->toThrow(QueryException::class);

    expect(ConnectedAccount::query()->count())->toBe(0);
});
