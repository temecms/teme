<?php

/**
 * Puts a plugin in the menu of everyone who may use it, in the part it fits, or
 * takes it out again (issue 1794). A person's own choice for their menu stays
 * theirs. Only whoever manages plugins may.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\PlacePluginInMenuInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class PlacePluginInMenu extends BaseOperation
{
    use AuthorizesPluginChanges;

    protected function validate(OperationInput $input): void
    {
        /** @var PlacePluginInMenuInput $input */
        if (! PluginRecord::query()->where('name', $input->name)->where('state', PluginRecord::ENABLED)->exists()) {
            throw ValidationException::withMessages(['plugin' => [__('Turn the plugin on first.')]]);
        }
    }

    protected function perform(OperationInput $input): bool
    {
        /** @var PlacePluginInMenuInput $input */
        PluginRecord::query()->where('name', $input->name)->update(['in_menu' => $input->forEveryone]);

        // The menu reads the enabled rows from the cache; nothing the workers run changes, so they stay up.
        DB::afterCommit(fn (): bool => Cache::memo()->forget(PluginRecords::CACHE_KEY));

        return $input->forEveryone;
    }
}
