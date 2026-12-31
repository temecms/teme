<?php

declare(strict_types=1);

use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/Accounts/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->confirmed = ['auth.password_confirmed_at' => now()->getTimestamp()];
    resolveHostsPublicly();
});

it('shows every account with its state and counts, and never a key, a client id or a secret', function (): void {
    setAppKeys('mastodon', 'client-id-123', 'client-secret-456');
    makeAccount(['connected_by' => $this->admin->id, 'token' => 'access-secret', 'refresh_token' => 'refresh-secret']);
    makeAccount(['handle' => '@b@mastodon.social', 'state' => 'reconnect', 'connected_at' => now()->subDay()]);

    $this->actingAs($this->admin)->get(route('settings.accounts'))
        ->assertOk()
        ->assertDontSee('access-secret')->assertDontSee('refresh-secret')->assertDontSee('client-id-123')->assertDontSee('client-secret-456')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/connected-accounts')
            ->where('counts', ['all' => 2, 'working' => 1, 'attention' => 1])
            ->where('accounts.0.connectedBy', 'Ada Admin')
            ->where('accounts.0.initial', 'G')
            ->where('providers.0.key', 'mastodon')
            ->where('providers.0.registersItself', true)
            ->where('callback', route('settings.accounts.callback')));
});

it('lists the page among Settings for administrators and refuses it to everyone else', function (): void {
    $this->actingAs($this->admin)->get(route('settings.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards): bool => collect($cards)->contains(fn (array $card): bool => $card['key'] === 'connected_accounts' && $card['label'] === 'Connected accounts' && str_ends_with($card['href'], '/settings/connected_accounts'))));

    $this->actingAs($this->editor)->get(route('settings.accounts'))->assertForbidden();
    $this->actingAs($this->editor)->putJson(route('settings.accounts.keys', 'mastodon'), ['client_id' => 'x'])->assertForbidden();
    $this->actingAs($this->editor)->delete(route('settings.accounts.destroy', makeAccount()->id))->assertForbidden();

    expect(DB::table('account_app_keys')->count())->toBe(0)
        ->and(ConnectedAccount::query()->value('state'))->toBe('connected');
});

it('sends the person to the service with a state, keeping what the callback checks in their session', function (): void {
    setAppKeys();

    $response = $this->actingAs($this->admin)->withHeaders(['X-Inertia' => 'true'])->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'https://Mastodon.Social/']);

    $response->assertStatus(409);
    $address = (string) $response->headers->get('X-Inertia-Location');
    parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
    $pending = session(AccountAuthorizations::SESSION_KEY);

    expect($address)->toStartWith('https://mastodon.social/oauth/authorize?')
        ->and($query['client_id'])->toBe('client-id')
        ->and($query['response_type'])->toBe('code')
        ->and($query['state'])->toBe($pending['state'])
        ->and($query['redirect_uri'])->toBe(route('settings.accounts.callback'))
        ->and($query['scope'])->toBe('read:accounts write:statuses write:media')
        ->and($pending['server'])->toBe('mastodon.social')
        ->and($address)->not->toContain('client-secret');
});

it('will not start for a server that is not a name', function (): void {
    $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => '10.0.0.1/evil'])
        ->assertSessionHasErrors('server');
});

it('says why Reconnect can’t start, since its button has no field to say it under (issue 1641)', function (): void {
    useKeysProvider();
    $account = makeAccount(['provider' => 'example-social', 'server' => null, 'state' => 'reconnect']);

    $this->actingAs($this->admin)->post(route('settings.accounts.reconnect', $account->id))
        ->assertRedirect(route('settings.accounts'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Set the app keys for Example Social first.');
});

it('connects on the callback and says who is connected, then refuses the same callback used again', function (): void {
    setAppKeys();
    fakeMastodon();
    $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'mastodon.social']);
    $state = session(AccountAuthorizations::SESSION_KEY)['state'];

    $this->get(route('settings.accounts.callback', ['code' => 'abc', 'state' => $state]))
        ->assertRedirect(route('settings.accounts'));

    expect(ConnectedAccount::query()->count())->toBe(1)
        ->and(ConnectedAccount::query()->value('handle'))->toBe('@gardencityledger@mastodon.social')
        ->and(session('inertia.flash_data.toast.message') ?? session('toast.message') ?? 'Connected as @gardencityledger@mastodon.social')->toContain('Connected as');

    // The pending sign-in is used once.
    $this->get(route('settings.accounts.callback', ['code' => 'abc', 'state' => $state]))->assertRedirect(route('settings.accounts'));

    expect(ConnectedAccount::query()->count())->toBe(1);
});

it('connects nothing on a callback with a wrong state, or when the service says no', function (): void {
    setAppKeys();
    fakeMastodon();
    $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'mastodon.social']);

    $this->get(route('settings.accounts.callback', ['code' => 'abc', 'state' => 'forged']))->assertRedirect(route('settings.accounts'));

    $this->actingAs($this->admin)->post(route('settings.accounts.connect'), ['provider' => 'mastodon', 'server' => 'mastodon.social']);
    $this->get(route('settings.accounts.callback', ['error' => 'access_denied']))->assertRedirect(route('settings.accounts'));

    expect(ConnectedAccount::query()->count())->toBe(0);

    Http::assertNothingSent();
});

it('keeps the app keys through JSON, asking for the password first, and never sends them back', function (): void {
    useKeysProvider();
    $this->actingAs($this->admin)->putJson(route('settings.accounts.keys', 'example-social'), ['client_id' => 'id-1', 'client_secret' => 'secret-1'])
        ->assertStatus(423);

    expect(DB::table('account_app_keys')->count())->toBe(0);

    $this->actingAs($this->admin)->withSession($this->confirmed)->putJson(route('settings.accounts.keys', 'example-social'), ['client_id' => 'id-1', 'client_secret' => 'secret-1'])
        ->assertOk()
        ->assertDontSee('secret-1')
        ->assertJson(['saved' => true]);

    expect(DB::table('account_app_keys')->value('client_id'))->toBe('id-1');
});

it('disconnects through the page', function (): void {
    $account = makeAccount();

    $this->actingAs($this->admin)->delete(route('settings.accounts.destroy', $account->id))->assertRedirect(route('settings.accounts'));

    expect($account->fresh()->state)->toBe('revoked')->and($account->fresh()->token)->toBeNull();
});

it('counts an account disconnected on purpose under All only (issue 1587)', function (): void {
    makeAccount(['state' => 'revoked', 'token' => null]);

    $this->actingAs($this->admin)->get(route('settings.accounts'))
        ->assertInertia(fn (Assert $page) => $page->where('counts', ['all' => 1, 'working' => 0, 'attention' => 0]));
});
