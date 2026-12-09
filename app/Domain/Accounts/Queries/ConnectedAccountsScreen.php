<?php

/**
 * Settings › Connected accounts' page: every account with its network, the
 * plugins that use it, who connected it and when, and its state; the
 * networks a person can connect on, what the plugins using each may do, and
 * whether the site's own app keys are set. No key, client id or secret is
 * ever read into it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Queries;

use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\AccountUses;
use App\Domain\Accounts\Models\AccountAppKey;
use App\Domain\Accounts\Models\AccountAppRegistration;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Models\User;

final readonly class ConnectedAccountsScreen
{
    public function __construct(private AccountProviders $providers, private AccountUses $uses) {}

    /**
     * Returns the page's props.
     *
     * @return array{accounts: list<array<string, mixed>>, counts: array{all: int, working: int, attention: int}, providers: list<array<string, mixed>>, registrations: list<array{provider: string, server: string, registeredAt: string, inUse: bool}>, callback: string}
     */
    public function data(): array
    {
        $providers = $this->providers->all();
        $uses = [];

        foreach (array_keys($providers) as $key) {
            $uses[$key] = $this->uses->by($key);
        }

        $accounts = ConnectedAccount::query()
            ->orderByRaw("state = 'revoked'")
            ->orderBy('connected_at', 'desc')
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'provider', 'label', 'handle', 'server', 'state', 'connected_by', 'connected_at', 'last_used_at']);
        $people = User::query()->whereIn('id', $accounts->pluck('connected_by')->filter()->unique()->all())->pluck('name', 'id');
        $rows = $accounts->map(fn (ConnectedAccount $account): array => [
            'id' => $account->id,
            'provider' => $account->provider,
            'network' => isset($providers[$account->provider]) ? $providers[$account->provider]->name : $account->provider,
            'label' => $account->label,
            'handle' => $account->handle,
            'initial' => mb_strtoupper(mb_substr(ltrim($account->label, '@'), 0, 1)),
            'state' => $account->state,
            'usedBy' => array_map(fn (array $use): array => ['label' => $use['label'], 'why' => $use['why']], $uses[$account->provider] ?? []),
            'connectedAt' => $account->connected_at->toIso8601String(),
            'connectedBy' => (string) ($people[$account->connected_by] ?? ''),
            'lastUsedAt' => $account->last_used_at?->toIso8601String(),
        ])->values()->all();

        $working = count(array_filter($rows, fn (array $row): bool => $row['state'] === ConnectedAccount::CONNECTED));
        $attention = count(array_filter($rows, fn (array $row): bool => $row['state'] !== ConnectedAccount::CONNECTED));
        $keys = AccountAppKey::query()->pluck('client_id', 'provider');
        $inUse = ConnectedAccount::query()->where('state', '!=', ConnectedAccount::REVOKED)->get(['provider', 'server'])
            ->map(fn (ConnectedAccount $account): string => $account->provider."\n".$account->server)->flip();
        $registrations = AccountAppRegistration::query()->orderBy('provider')->orderBy('server')->get(['provider', 'server', 'registered_at'])
            ->map(fn (AccountAppRegistration $row): array => [
                'provider' => $row->provider,
                'server' => $row->server,
                'registeredAt' => $row->registered_at->toIso8601String(),
                'inUse' => $inUse->has($row->provider."\n".$row->server),
            ])->values()->all();

        return [
            'accounts' => $rows,
            'counts' => ['all' => count($rows), 'working' => $working, 'attention' => $attention],
            'providers' => array_values(array_map(fn ($provider): array => [
                'key' => $provider->key,
                'name' => $provider->name,
                'serverField' => $provider->serverField,
                // A provider Teme registers on itself has no keys to set: connecting asks the server for an app.
                'registersItself' => $provider->registersItself(),
                'keysSet' => $provider->registersItself() || (isset($keys[$provider->key]) && $keys[$provider->key] !== ''),
                'uses' => $uses[$provider->key] ?? [],
            ], $providers)),
            'registrations' => $registrations,
            // The address to give the service when making the site's app there; worked out now, never stored.
            'callback' => route('settings.accounts.callback'),
        ];
    }
}
