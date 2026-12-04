<?php

/**
 * Saves a record in a plugin's area (docs/plans/plugin-sockets-2.md, A8):
 * for a person who holds the area's permission, the values checked against
 * the record's declared form, hidden fields left out, then handed to the
 * plugin inside this transaction. Never as the operator, never with
 * elevation. Returns the record's id and whether anything changed.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\Operations\Concerns\WritesPluginArea;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Operations\OperationInput;

final class SavePluginRecord extends BaseOperation
{
    use WritesPluginArea;

    /** The budget of one write, in milliseconds. */
    public const int WRITE_BUDGET_MS = 2_000;

    protected function authorize(OperationInput $input): void
    {
        /** @var SavePluginRecordInput $input */
        $this->writable($input->code, $input->record, $input->actorId);
    }

    /**
     * What validate() read from the plugin for this save, for perform() to use, so a save asks the plugin once for its stored values and once for each choice list (issue 845).
     *
     * @var array{input: OperationInput, stored: array<string, mixed>, offered: array<string, list<array{value: string, label: string}>|null>}|null
     */
    private ?array $answered = null;

    protected function validate(OperationInput $input): void
    {
        /** @var SavePluginRecordInput $input */
        $plugin = $this->writable($input->code, $input->record, $input->actorId);
        $stored = $this->stored($plugin, $input);
        $offered = $this->offered($plugin, $input->record);
        $this->answered = ['input' => $input, 'stored' => $stored, 'offered' => $offered];

        AreaForms::validated($plugin->area->fields($input->record), $input->values, $input->actorId, $plugin->label, $stored, $offered);
    }

    /**
     * @return array{id: string, changed: bool}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var SavePluginRecordInput $input */
        $plugin = $this->writable($input->code, $input->record, $input->actorId);
        $answered = $this->answered !== null && $this->answered['input'] === $input ? $this->answered : null;
        $stored = $answered['stored'] ?? $this->stored($plugin, $input);
        $offered = $answered['offered'] ?? $this->offered($plugin, $input->record);
        $this->answered = null;
        $values = AreaForms::validated($plugin->area->fields($input->record), $input->values, $input->actorId, $plugin->label, $stored, $offered);
        $context = AreaContexts::for($input->code, $input->actorId);
        $record = AreaWords::text($plugin->code, (string) ($plugin->area->record($input->record)['label'] ?? ''));

        // The code fields' inline scripts wait for approval, asked in this transaction (A-T9).
        CodeScripts::request($plugin->code, CodeScripts::inArea($record, $plugin->area->fields($input->record), $values), $input->actorId, 'plugins.area.show', ['code' => $plugin->code]);

        $saved = $this->write($plugin, fn (PluginArea $data): Saved => $data->save($input->record, $input->id, $values, $context));

        return ['id' => $saved->id, 'changed' => $saved->changed];
    }

    /**
     * The values the record stores now, by key, as the plugin reads them for
     * this person; nothing for a new record or one the plugin can't read.
     *
     * @return array<string, mixed>
     */
    private function stored(AreaPlugin $plugin, SavePluginRecordInput $input): array
    {
        if ($input->id === null) {
            return [];
        }

        $failed = null;

        return app(AreaReads::class)->values($plugin, $input->record, $input->id, $plugin->area->fields($input->record), AreaContexts::for($input->code, $input->actorId), $failed) ?? [];
    }

    /**
     * The options each select whose choices come from the plugin offers now,
     * by field key: null where the plugin couldn't answer.
     *
     * @return array<string, list<array{value: string, label: string}>|null>
     */
    private function offered(AreaPlugin $plugin, string $record): array
    {
        $offered = [];

        foreach ($plugin->area->fields($record) as $field) {
            if (($field['choices'] ?? null) !== 'plugin') {
                continue;
            }

            $failed = null;
            $offered[(string) $field['key']] = app(AreaReads::class)->fieldChoices($plugin, $record, (string) $field['key'], $failed);
        }

        return $offered;
    }
}
