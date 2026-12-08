<?php

/**
 * Records what became of a plugin's settings in a run (issue 463): its map
 * row of type plugin-options, keyed by the plugin's code, with the run that
 * met it, so the report has a row for them beside the plugin's records.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Concerns\LocksObjects;
use App\Domain\Import\Operations\Input\RecordPluginOptionsInput;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;

final class RecordPluginOptions extends BaseOperation
{
    use AuthorizesImports;
    use LocksObjects;

    /** The map type of a plugin's settings. */
    public const string TYPE = 'plugin-options';

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): null
    {
        /** @var RecordPluginOptionsInput $input */
        $ref = new SourceRef(self::TYPE, $input->code);
        $this->lockObject($input->sourceId, $ref);

        ImportMapEntry::query()->updateOrCreate(
            ['source_id' => $input->sourceId, 'object_type' => $ref->type, 'object_id' => $ref->id],
            [
                // As a plugin's records are mapped: the plugin's code stands for what it kept.
                'teme_type' => 'plugin',
                'teme_id' => $input->code,
                'status' => $input->outcome->status(),
                'outcome' => $input->outcome,
                'source_hash' => null,
                'facts' => [],
                'run_id' => $input->runId,
                'imported_at' => now(),
            ],
        );

        return null;
    }
}
