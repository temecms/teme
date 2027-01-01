<?php

/**
 * Removes an editorial stage a plugin made while it ran (issue 2041). The
 * drafts in it go to another of the plugin's stages, or become plain drafts,
 * in the same transaction, so none is left in a stage that isn't there.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\RemovePluginStageInput;
use App\Domain\Plugins\Stages\MadeStages;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class RemovePluginStage extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var RemovePluginStageInput $input */
        MadeStages::require($input->plugin);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RemovePluginStageInput $input */
        $this->check(MadeStages::require($input->plugin), $input);
    }

    protected function perform(OperationInput $input): null
    {
        /** @var RemovePluginStageInput $input */
        $record = MadeStages::require($input->plugin, lock: true);
        $this->check($record, $input);

        DB::table(MadeStages::TABLE)->where('plugin_id', $record->id)->where('key', $input->key)->delete();

        // Not through Eloquent: a stage is no edit, so each draft's own last change stays.
        DB::table('contents')->where('stage', $record->code.':'.$input->key)
            ->update(['stage' => $input->draftsTo === null ? null : $record->code.':'.$input->draftsTo]);

        return null;
    }

    /**
     * @throws ValidationException
     */
    private function check(PluginRecord $record, RemovePluginStageInput $input): void
    {
        $declared = array_column(PluginStages::declaredBy($record), 'key');
        $made = array_column(MadeStages::of($record), 'key');

        if (in_array($input->key, $declared, true)) {
            throw ValidationException::withMessages(['stage' => __('The plugin’s manifest declares the stage :key, so it is changed there.', ['key' => $input->key])]);
        }

        if (! in_array($input->key, $made, true)) {
            throw ValidationException::withMessages(['stage' => __('The plugin has no stage :key.', ['key' => $input->key])]);
        }

        if ($input->draftsTo !== null && ($input->draftsTo === $input->key || ! in_array($input->draftsTo, [...$declared, ...$made], true))) {
            throw ValidationException::withMessages(['stage' => __('Its drafts can go only to another of the plugin’s stages, or to none.')]);
        }
    }
}
