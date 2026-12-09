<?php

/**
 * Drops a plugin's recorded tables (I-3442) and removes its saved
 * settings group and stored secrets: a person who holds plugins.manage,
 * after their password, or the operator. The plugin must be disabled, or
 * its code gone. Works from the row alone, so a plugin whose code is gone
 * can still have its data removed. Keeps the row and its consent. Field
 * values in items stay until the type is removed. Its own values on items
 * (PluginItemValues) stay too, unless asked to go, when they leave every
 * version of every item. Returns the tables dropped.
 *
 * @package Teme
 * @since   0.8.0-alpha.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Concerns\RemovesPluginRows;
use App\Domain\Plugins\Operations\Input\RemovePluginDataInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seo\PluginItemValues;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class RemovePluginData extends BaseOperation implements RequiresElevation
{
    use AuthorizesPluginChanges;
    use RemovesPluginRows;

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly PluginRecords $records,
        private readonly PluginMigrations $migrations,
        private readonly SecurityLog $log,
    ) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RemovePluginDataInput $input */
        $record = PluginRecord::query()->where('name', $input->name)->first();

        if ($record === null) {
            throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);
        }

        if ($record->state === PluginRecord::ENABLED && ! $this->codeGone($input->name)) {
            throw ValidationException::withMessages(['plugin' => ['Disable it before you remove its data.']]);
        }

        if ($this->migrations->ownedTables($record->migrations) === [] && ! $this->hasSettings($record->code) && ! $this->hasValues($record->code, $input->deleteValues)) {
            throw ValidationException::withMessages(['plugin' => ['It has no tables to remove.']]);
        }
    }

    /**
     * @return list<string>
     */
    protected function perform(OperationInput $input): array
    {
        /** @var RemovePluginDataInput $input */
        $record = PluginRecord::query()->where('name', $input->name)->lockForUpdate()->first();

        if ($record === null) {
            throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);
        }

        if ($record->state === PluginRecord::ENABLED && ! $this->codeGone($input->name)) {
            throw ValidationException::withMessages(['plugin' => ['Disable it before you remove its data.']]);
        }

        if ($this->migrations->ownedTables($record->migrations) === [] && ! $this->hasSettings($record->code) && ! $this->hasValues($record->code, $input->deleteValues)) {
            throw ValidationException::withMessages(['plugin' => ['It has no tables to remove.']]);
        }

        $removed = $this->removeRows($record, $input->deleteValues);
        $tables = $removed['tables'];

        $this->log->record(SecurityEventType::PluginDataRemoved, $input->actorId(), context: [
            'plugin' => $input->name,
            'tables' => $tables,
            'settings_removed' => $removed['settings'],
            'secrets_removed' => $removed['secrets'],
            'items_cleared' => $removed['items'],
        ]);
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$record->code, ['plugin:'.$record->code]));

        DB::afterCommit(fn () => $this->records->changed());

        return $tables;
    }

    /**
     * Whether its own values on items are asked to go and any item holds them.
     */
    private function hasValues(string $code, bool $asked): bool
    {
        return $asked && PluginItemValues::itemIds($code) !== [];
    }

    /**
     * Whether the plugin has a saved settings group, secrets included.
     */
    private function hasSettings(string $code): bool
    {
        return SettingsGroupRecord::query()->where('group_key', 'plugin.'.$code)->exists();
    }

    /**
     * Whether the plugin's code is no longer installed, so its tables may
     * be removed even while the row still says enabled.
     */
    private function codeGone(string $name): bool
    {
        $found = $this->registry->find($name);

        return $found === null || $found->manifest === null;
    }
}
