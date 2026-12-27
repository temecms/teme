<?php

/**
 * Saves a record in a plugin's area (docs/plans/plugin-sockets-2.md, A8):
 * for a person who holds the area's permission, the values checked against
 * the record's declared form, hidden fields left out, then handed to the
 * plugin inside this transaction. Never as the operator. Asks for the
 * password only when the save puts a script or a website on the site's
 * pages, for a person who may change site code (issue 1877). Returns the
 * record's id and whether anything changed.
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
use App\Domain\Plugins\Area\AreaSecrets;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\WritesPluginArea;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\RecordHosts;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class SavePluginRecord extends BaseOperation implements RequiresElevation
{
    use WritesPluginArea;

    /** The budget of one write, in milliseconds. */
    public const int WRITE_BUDGET_MS = 2_000;

    public function requiresElevation(OperationInput $input): bool
    {
        /** @var SavePluginRecordInput $input */
        if (! $input->approves) {
            return false;
        }

        $plugin = $this->writable($input->code, $input->record, $input->actorId);
        $own = $this->own($plugin, $input, $input->values);

        return $own !== null && ($own['scripts'] !== [] || $own['websites'] !== []);
    }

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

    /**
     * The stored values read for this save, once, whoever asks first.
     *
     * @var array{input: OperationInput, stored: array<string, mixed>}|null
     */
    private ?array $read = null;

    protected function validate(OperationInput $input): void
    {
        /** @var SavePluginRecordInput $input */
        $plugin = $this->writable($input->code, $input->record, $input->actorId);
        $stored = $this->stored($plugin, $input);
        $offered = $this->offered($plugin, $input->record);
        $this->answered = ['input' => $input, 'stored' => $stored, 'offered' => $offered];

        $values = AreaForms::validated($plugin->area->fields($input->record), $input->values, $input->actorId, $plugin->label, $stored, $offered);

        // A new secret needs room among the plugin's area secrets.
        foreach (AreaSecrets::fieldKeys($plugin->area->fields($input->record)) as $field) {
            if (in_array($values[$field]['action'] ?? 'keep', ['set', 'generate'], true) && AreaSecrets::full($plugin->code, $input->id === null ? '' : AreaSecrets::key($input->record, $field, $input->id))) {
                throw ValidationException::withMessages(["values.{$field}" => __('A plugin keeps at most 2,000 secrets in its area.')]);
            }
        }
    }

    /**
     * @return array{id: string, changed: bool, generated: array<string, string>, waiting: list<string>, approved: array{scripts: int, websites: int}}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var SavePluginRecordInput $input */
        $plugin = $this->writable($input->code, $input->record, $input->actorId);
        $answered = $this->answered !== null && $this->answered['input'] === $input ? $this->answered : null;
        $stored = $answered['stored'] ?? $this->stored($plugin, $input);
        $offered = $answered['offered'] ?? $this->offered($plugin, $input->record);
        $this->answered = null;
        $fields = $plugin->area->fields($input->record);
        $values = AreaForms::validated($fields, $input->values, $input->actorId, $plugin->label, $stored, $offered);

        // The plugin is told only whether a secret is set; core keeps the value, once the record has its id.
        $secrets = AreaSecrets::fieldKeys($fields);
        $actions = [];
        $current = $input->id === null || $secrets === [] ? [] : AreaSecrets::status($plugin->code, $input->record, $input->id, $fields);

        foreach ($secrets as $field) {
            if (! array_key_exists($field, $values)) {
                continue;
            }

            $action = $values[$field];
            $values[$field] = ['set' => match ($action['action']) {
                'set', 'generate' => true,
                'remove' => false,
                default => $current[$field]['set'] ?? false,
            }];

            if ($action['action'] !== 'keep') {
                $actions[$field] = $action;
            }
        }

        $context = AreaContexts::for($input->code, $input->actorId);
        $record = AreaWords::text($plugin->code, (string) ($plugin->area->record($input->record)['label'] ?? ''));

        // The code fields' inline scripts wait for approval, asked in this transaction (A-T9); those the person may approve themselves are approved by this save.
        $approved = CodeScripts::request($plugin->code, CodeScripts::inArea($record, $plugin->area->fields($input->record), $values), $input->actorId, 'plugins.area.show', ['code' => $plugin->code], $this->own($plugin, $input, $values));
        $this->read = null;

        $saved = $this->write($plugin, fn (PluginArea $data): Saved => $data->save($input->record, $input->id, $values, $context));

        $lengths = [];

        foreach ($fields as $field) {
            if (is_int($field['generate'] ?? null)) {
                $lengths[(string) $field['key']] = $field['generate'];
            }
        }

        $generated = AreaSecrets::apply($plugin->code, $input->record, $saved->id, $actions, $lengths, $input->actorId);

        return ['id' => $saved->id, 'changed' => $saved->changed || $actions !== [], 'generated' => $generated, 'waiting' => $this->hosts($plugin, $input, $values), 'approved' => $approved];
    }

    /**
     * The outside hosts this record names that no one has agreed to yet; a
     * hidden field's value isn't among the checked values, so it names none.
     *
     * @param  array<string, mixed>  $values
     *
     * @return list<string>
     */
    private function hosts(AreaPlugin $plugin, SavePluginRecordInput $input, array $values): array
    {
        $record = PluginRecord::query()->where('name', $plugin->name)->first();
        $manifest = app(PluginRegistry::class)->find($plugin->name)?->manifest;

        if ($record === null || $manifest === null) {
            return [];
        }

        $declared = $plugin->area->record($input->record) ?? [];
        $title = $values[$declared['titleField'] ?? ''] ?? '';

        return app(RecordHosts::class)->named($record, $plugin->label, is_string($title) && $title !== '' ? $title : AreaWords::text($plugin->code, (string) ($declared['label'] ?? '')), RecordHosts::in($record->consent, $manifest, $input->record, $values), $input->actorId);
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

        if ($this->read !== null && $this->read['input'] === $input) {
            return $this->read['stored'];
        }

        $failed = null;
        $stored = app(AreaReads::class)->values($plugin, $input->record, $input->id, $plugin->area->fields($input->record), AreaContexts::for($input->code, $input->actorId), $failed) ?? [];
        $this->read = ['input' => $input, 'stored' => $stored];

        return $stored;
    }

    /**
     * What this save brings to the site's pages that the person saving
     * approves by saving; null when they may not change site code, or the
     * save doesn't say it approves.
     *
     * @param  array<array-key, mixed>  $values
     *
     * @return array{scripts: list<string>, websites: list<array{kind: string, host: string, place: string}>}|null
     */
    private function own(AreaPlugin $plugin, SavePluginRecordInput $input, array $values): ?array
    {
        if (! $input->approves || ! CodeScripts::approver(User::query()->find($input->actorId))) {
            return null;
        }

        $fields = $plugin->area->fields($input->record);
        $label = AreaWords::text($plugin->code, (string) ($plugin->area->record($input->record)['label'] ?? ''));

        return CodeScripts::brought($plugin->code, CodeScripts::inArea($label, $fields, $values), CodeScripts::inArea($label, $fields, $this->stored($plugin, $input)));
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
