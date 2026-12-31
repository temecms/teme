<?php

/**
 * Makes an editorial stage for a plugin while it runs, or changes one it made
 * (issue 2041), held to the rules its manifest's stages are. Who may do so is
 * the plugin's own to ask, on its own screen, as with everything it keeps.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\SavePluginStageInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Stages\MadeStages;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Plugins\Stages\StageDeclarations;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class SavePluginStage extends BaseOperation
{
    public function __construct(private readonly PluginRegistry $plugins) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var SavePluginStageInput $input */
        MadeStages::require($input->plugin);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SavePluginStageInput $input */
        $this->check(MadeStages::require($input->plugin), $input);
    }

    protected function perform(OperationInput $input): null
    {
        /** @var SavePluginStageInput $input */
        $record = MadeStages::require($input->plugin, lock: true);
        // Again under the lock: another request may have made the twelfth.
        $this->check($record, $input);

        DB::table(MadeStages::TABLE)->updateOrInsert(['plugin_id' => $record->id, 'key' => $input->stage->key], [
            'label' => trim($input->stage->label),
            'tone' => $input->stage->tone,
            'order' => $input->stage->order,
            'permission' => $input->stage->permission,
        ]);

        return null;
    }

    /**
     * @throws ValidationException
     */
    private function check(PluginRecord $record, SavePluginStageInput $input): void
    {
        $stage = $input->stage;
        $declared = PluginStages::declaredBy($record);

        if (in_array($stage->key, array_column($declared, 'key'), true)) {
            throw ValidationException::withMessages(['stage' => __('The plugin’s manifest declares the stage :key, so it is changed there.', ['key' => $stage->key])]);
        }

        // Judged as the whole list a manifest would give, so the limit and the keys are one rule.
        $others = array_filter([...$declared, ...MadeStages::of($record)], fn (array $one): bool => $one['key'] !== $stage->key);
        $list = array_map(
            fn (array $one): array => array_filter($one, fn (mixed $value): bool => $value !== null),
            [...array_values($others), ['key' => $stage->key, 'label' => $stage->label, 'tone' => $stage->tone, 'order' => $stage->order, 'permission' => $stage->permission]],
        );
        $errors = StageDeclarations::errors($list, $this->permissions($record));

        if (strlen($record->code) + 1 + strlen($stage->key) > StageDeclarations::STORED) {
            $errors[] = __('The stage :key is too long beside the plugin’s code: both, with a colon, must fit in :most characters.', ['key' => $stage->key, 'most' => StageDeclarations::STORED]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['stage' => $errors[0]]);
        }
    }

    /**
     * The ids of the permissions the plugin declares.
     *
     * @return list<string>
     */
    private function permissions(PluginRecord $record): array
    {
        $manifest = $this->plugins->find((string) $record->name)?->manifest;

        return $manifest === null ? [] : array_column(PluginPermissions::declared($manifest), 'id');
    }
}
