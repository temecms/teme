<?php

/**
 * The stages a plugin made while it ran (issue 2041), as its record's
 * declared ones are read, and the record of a plugin that may make them.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Stages;

use App\Domain\Plugins\Models\PluginRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Plugins\Capability;

final class MadeStages
{
    public const string TABLE = 'plugin_stages';

    /**
     * The stages this plugin made; none, and nothing is read, for one that wasn't granted content.statuses.
     *
     * @return list<array{key: string, label: string, tone: string, order: int, permission: string|null}>
     */
    public static function of(PluginRecord $record): array
    {
        if (! self::granted($record)) {
            return [];
        }

        return array_values(DB::table(self::TABLE)->where('plugin_id', $record->id)->orderBy('order')->orderBy('key')->get()->map(fn (object $row): array => [
            'key' => (string) $row->key,
            'label' => (string) $row->label,
            'tone' => (string) $row->tone,
            'order' => (int) $row->order,
            'permission' => $row->permission === null ? null : (string) $row->permission,
        ])->all());
    }

    /**
     * The plugin's row, locked, or a refusal unless it is on and was granted content.statuses.
     *
     * @throws AuthorizationException
     */
    public static function require(string $code, bool $lock = false): PluginRecord
    {
        $record = PluginRecord::query()->where('code', $code)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        if ($record === null || $record->state !== PluginRecord::ENABLED || ! self::granted($record)) {
            throw new AuthorizationException(__('This plugin may not add stages to drafts.'));
        }

        return $record;
    }

    private static function granted(PluginRecord $record): bool
    {
        return in_array(Capability::ContentStatuses->value, (array) ($record->consent['capabilities'] ?? []), true);
    }
}
