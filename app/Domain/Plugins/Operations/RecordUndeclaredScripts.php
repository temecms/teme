<?php

/**
 * Keeps, on the plugin's own row, that this version of it writes a script
 * straight into the pages without declaring it, so the Plugins screen warns
 * however often the cache is cleared. Written once per version, after the
 * page that found it was sent; enabling the plugin again empties it with its
 * other faults. Only a finding this request's drawing made may be recorded.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\RecordUndeclaredScriptsInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Operations\OperationInput;

final class RecordUndeclaredScripts extends BaseOperation
{
    public function __construct(private readonly UndeclaredScripts $found) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var RecordUndeclaredScriptsInput $input */
        if (! $this->found->foundNow($input->name, $input->version)) {
            throw new AuthorizationException('Only a page that found the script may record it.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * Whether it was written: false when the row is gone, the plugin isn't enabled, or this version is already recorded.
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RecordUndeclaredScriptsInput $input */
        $record = PluginRecord::query()->where('name', $input->name)->lockForUpdate()->first();

        if ($record === null || $record->state !== PluginRecord::ENABLED || $record->version !== $input->version || UndeclaredScripts::recordedIn($record->faults, $input->version)) {
            return false;
        }

        $now = now()->toIso8601String();
        $faults = $record->faults;
        $faults[UndeclaredScripts::FAULT] = [
            'hook' => UndeclaredScripts::class,
            'version' => $input->version,
            'count' => 1,
            'first_at' => $now,
            'last_at' => $now,
            'error' => UndeclaredScripts::MESSAGE,
        ];

        // The query builder, so updated_at stays: a finding is not an edit of the plugin.
        PluginRecord::query()->whereKey($record->getKey())->update(['faults' => json_encode($faults, JSON_THROW_ON_ERROR)]);

        return true;
    }

    /**
     * Forgets the enabled rows the pages read, so the next page sees the finding kept and notes nothing.
     */
    protected function afterCommit(mixed $result): void
    {
        if ($result === true) {
            Cache::memo()->forget(PluginRecords::CACHE_KEY);
        }
    }
}
