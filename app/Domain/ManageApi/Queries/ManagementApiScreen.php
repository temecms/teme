<?php

/**
 * Settings › Apps and AI assistants: the switch and the limits as the
 * settings form draws them, every token and connected app with its person,
 * what it may do and how much it did, and the choices a new one takes. A
 * token's secret is never read: only its start, shown in its sheet.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Queries;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\ManageApiSettings;
use App\Domain\ManageApi\Models\ApiKey;
use App\Domain\Settings\Queries\SettingsForm;
use App\Models\User;
use RuntimeException;

final readonly class ManagementApiScreen
{
    public function __construct(private SettingsForm $form, private ChangesMade $changes) {}

    /**
     * Returns the page's props: the group's description, its switch and
     * limit fields with their values and version, what is connected, the
     * people a token may work as, the ticks and the ready sets, and the two
     * addresses. One that was stopped is not listed.
     *
     * @return array<string, mixed>
     */
    public function data(?User $viewer = null): array
    {
        $group = $this->form->find(ManageApiSettings::KEY) ?? throw new RuntimeException('No settings group [management_api] is registered.');
        $fields = array_column($group['fields'], null, 'key');

        $keys = ApiKey::query()
            ->whereNull('revoked_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get();
        $people = User::query()->whereIn('id', $keys->pluck('user_id')->unique()->all())->pluck('name', 'id');
        $made = $this->changes->counts(array_values($keys->map(fn (ApiKey $key): string => $key->id)->all()));

        return [
            'description' => $group['group']['description'],
            'switch' => $fields[ManageApiSettings::ENABLED],
            'limits' => [$fields[ManageApiSettings::PER_MINUTE], $fields[ManageApiSettings::CHANGES_PER_HOUR]],
            'values' => $group['values'],
            'version' => $group['version'],
            'address' => url('/mcp'),
            'endpoint' => rtrim(url('/api/manage/v1'), '/'),
            'connections' => $keys->map(fn (ApiKey $key): array => [
                'id' => $key->id,
                'name' => $key->name,
                'start' => $key->token_start,
                'person' => (string) ($people[$key->user_id] ?? ''),
                'may' => AppAccess::ticksOf($key->abilities),
                'only' => self::only($key),
                'changes' => $made[$key->id] ?? 0,
                'createdAt' => $key->created_at?->toIso8601String(),
                'lastUsedAt' => $key->last_used_at?->toIso8601String(),
                'expiresAt' => $key->expires_at?->toIso8601String(),
                'live' => $key->isLive(),
            ])->values()->all(),
            'people' => $this->people($viewer),
            'groups' => AppAccess::groups(),
            'sets' => AppAccess::sets(),
        ];
    }

    /**
     * Who a token may work as, by name: at most 500, those with a role
     * before accounts with none, and always whoever is looking (issue 1620).
     *
     * @return list<array{value: string, label: string}>
     */
    private function people(?User $viewer): array
    {
        $people = User::query()
            ->whereNull('suspended_at')
            ->withExists('roles')
            ->orderByDesc('roles_exists')
            ->orderBy('name')
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'name']);

        if ($viewer !== null && ! $people->contains($viewer)) {
            $people->push($viewer);
        }

        return $people
            ->sortBy(fn (User $user): string => mb_strtolower((string) $user->name), SORT_NATURAL)
            ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => (string) $user->name])
            ->values()
            ->all();
    }

    /**
     * What a token may do, ability by ability, when no choice of ticks says
     * it: one made before Teme 5.0 keeps exactly what it was given. Null for
     * any other.
     *
     * @return list<string>|null
     */
    private static function only(ApiKey $key): ?array
    {
        $given = array_map(fn (ApiAbility $ability): string => $ability->value, $key->abilities());

        return array_diff($given, AppAccess::abilitiesOf(AppAccess::ticksOf($given))) === []
            ? null
            : array_map(fn (ApiAbility $ability): string => $ability->label(), $key->abilities());
    }
}
