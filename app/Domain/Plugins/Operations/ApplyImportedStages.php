<?php

/**
 * Gives the drafts an import brought across the stage an enabled plugin maps
 * their WordPress status to, for a site imported before the plugin was turned
 * on: a one-off, run by hand (issue 972). A draft already in a stage is left
 * where it is, and only a draft is touched.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\ApplyImportedStagesInput;
use App\Domain\Plugins\Stages\PluginStages;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ApplyImportedStages extends BaseOperation
{
    use AuthorizesPluginChanges;

    public function __construct(private readonly PluginStages $stages) {}

    protected function validate(OperationInput $input): void
    {
        /** @var ApplyImportedStagesInput $input */
        if ($this->mapOf($input->code) === []) {
            throw ValidationException::withMessages(['plugin' => __('That plugin is off, or it maps no WordPress status to a stage.')]);
        }
    }

    /**
     * How many drafts got a stage.
     */
    protected function perform(OperationInput $input): int
    {
        /** @var ApplyImportedStagesInput $input */
        $given = 0;

        foreach ($this->mapOf($input->code) as $status => $stage) {
            // Not through Eloquent: a stage is no edit, so the draft's own last change stays.
            $given += DB::table('contents')
                ->where('status', 'draft')
                ->whereNull('stage')
                ->whereIn('id', DB::table('import_map')
                    ->select('teme_id')
                    ->where('teme_type', 'content')
                    ->where('source_status', $status)
                    ->whereNotNull('teme_id'))
                ->update(['stage' => $stage]);
        }

        return $given;
    }

    /**
     * The plugin's WordPress statuses and the stored stage each gives.
     *
     * @return array<string, string>
     */
    private function mapOf(string $code): array
    {
        $record = PluginRecord::query()->where('code', $code)->where('state', PluginRecord::ENABLED)->first();

        if ($record === null) {
            return [];
        }

        return array_filter($this->stages->importMaps(), fn (string $stage): bool => str_starts_with($stage, $code.':'));
    }
}
