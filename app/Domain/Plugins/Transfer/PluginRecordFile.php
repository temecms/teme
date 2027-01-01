<?php

/**
 * A plugin's records to and from a settings file (issue 966): the export of
 * each record whose area declares `transfer` and whose plugin answers
 * TransfersRecords, with secrets left out and people and terms written as
 * email and slug; and the preview of what applying would change, record by
 * record. Reads only. Applying a record is SavePluginRecord, one write each.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Transfer;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaSecrets;
use App\Domain\Plugins\Area\AreaTooSlow;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Users\Actors;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\RecordPage;
use Teme\Contracts\Admin\TransfersRecords;
use Throwable;

final readonly class PluginRecordFile
{
    /** The longest a plugin may take to answer one key or one record's values, in milliseconds. */
    public const int CALL_BUDGET_MS = 250;

    /** The longest a plugin may take to answer one page of an export, in milliseconds. */
    public const int PAGE_BUDGET_MS = 2_000;

    /** The most pages one record's export reads. */
    public const int MOST_PAGES = 200;

    /** The most records one file holds: what its preview checks, and so what an export gives. */
    public const int MOST_ROWS = 5_000;

    public function __construct(
        private PluginAreas $areas,
        private ListenerFaults $faults,
        private ColumnClock $clock,
    ) {}

    /**
     * The records this plugin's area carries in a file: each record's id, label, plural and the field that names it. Empty when none declares `transfer`, or the plugin answers no TransfersRecords.
     *
     * @return list<array{id: string, label: string, plural: string, key: string}>
     */
    public function declared(string $code): array
    {
        $plugin = $this->areas->find($code);

        if ($plugin === null || ! $plugin->data instanceof TransfersRecords) {
            return [];
        }

        $declared = [];

        foreach ($plugin->area->records as $record) {
            if ($record['transfer'] !== null) {
                $declared[] = ['id' => $record['id'], 'label' => $record['label'], 'plural' => $record['plural'], 'key' => $record['transfer']];
            }
        }

        return $declared;
    }

    /**
     * Every declared record's values, a page at a time, with secrets left out.
     *
     * @return array{records: array<string, list<array{key: string, values: array<string, mixed>}>>, leftOut: array<string, list<string>>}
     *
     * @throws PluginSettingsRefused when the plugin can't answer; nothing is exported
     */
    public function export(string $code): array
    {
        $plugin = $this->areas->find($code);
        $records = [];
        $leftOut = [];
        $count = 0;

        foreach ($this->declared($code) as $declared) {
            if ($plugin === null) {
                break;
            }

            $fields = $plugin->area->fields($declared['id']);
            $items = [];
            $after = null;

            for ($page = 1; ; $page++) {
                if ($page > self::MOST_PAGES) {
                    throw new PluginSettingsRefused(__(':record has too many to export in one file.', ['record' => $declared['label']]));
                }

                $answer = $this->call($plugin, 'export', fn (PluginArea&TransfersRecords $data): mixed => $data->exportRecords($declared['id'], $after), self::PAGE_BUDGET_MS);
                $answered = $answer['value'];

                if (! $answer['ok'] || ! $answered instanceof RecordPage) {
                    throw new PluginSettingsRefused(__(':plugin couldn’t export its :plural. Nothing was exported.', ['plugin' => $plugin->label, 'plural' => $declared['plural']]));
                }

                foreach ($answered->items as $item) {
                    if ($item['key'] === '') {
                        throw new PluginSettingsRefused(__(':plugin gave a :record without its key. Nothing was exported.', ['plugin' => $plugin->label, 'record' => $declared['label']]));
                    }

                    $items[] = ['key' => $item['key'], 'values' => $this->out($fields, $item['values'])];

                    // No more than an import takes, or the file could never be read back (issue 1600).
                    if (++$count > self::MOST_ROWS) {
                        throw new PluginSettingsRefused(__(':plugin has more than :count records, the most one file can bring to another site. Nothing was exported.', ['plugin' => $plugin->label, 'count' => number_format(self::MOST_ROWS)]));
                    }
                }

                $after = $answered->next;

                if ($after === null) {
                    break;
                }
            }

            $records[$declared['id']] = $items;
            $secrets = $this->secretKeys($fields);

            if ($secrets !== []) {
                $leftOut[$declared['id']] = $secrets;
            }
        }

        return ['records' => $records, 'leftOut' => $leftOut];
    }

    /**
     * What applying the file's records would do, record by record: each row new, changed (field by field, old → new), unchanged or refused with its sentence; and the writes Apply makes. Writes nothing.
     *
     * @param  array<array-key, mixed>  $records  the file's records, by record id
     *
     * @return array{
     *     rows: array<string, array{label: string, new: list<array{key: string, to: array<string, mixed>}>, changed: list<array{key: string, changes: list<array{field: string, label: string, from: mixed, to: mixed}>}>, unchanged: list<string>, refused: list<array{key: string, why: string}>}>,
     *     writes: list<array{record: string, key: string, id: string|null, values: array<string, mixed>}>,
     *     unmatched: list<array{record: string, names: list<string>}>,
     *     leftOut: array<string, list<string>>,
     *     stamp: string
     * }
     *
     * @throws PluginSettingsRefused
     */
    public function preview(string $code, array $records, ?string $actorId = null): array
    {
        $plugin = $this->areas->find($code) ?? throw new PluginSettingsRefused(__('This plugin has no records to read.'));
        $rows = [];
        $writes = [];
        $unmatched = [];
        $leftOut = [];
        $seen = [];
        $count = 0;

        foreach ($records as $recordId => $items) {
            $recordId = (string) $recordId;

            if ($this->declaredRecord($plugin, $recordId) === null) {
                $unmatched[] = ['record' => $recordId, 'names' => [__('not a record of this plugin')]];

                continue;
            }

            if (! is_array($items) || ! array_is_list($items)) {
                throw new PluginSettingsRefused(__('The records in that file need a list of items for each record.'));
            }

            $fields = $plugin->area->fields($recordId);
            $label = $plugin->area->record($recordId)['plural'] ?? $recordId;
            $rows[$recordId] = ['label' => $label, 'new' => [], 'changed' => [], 'unchanged' => [], 'refused' => [], 'notFound' => []];
            $secrets = $this->secretKeys($fields);

            if ($secrets !== []) {
                $leftOut[$recordId] = $secrets;
            }

            foreach ($items as $item) {
                if (++$count > self::MOST_ROWS) {
                    throw new PluginSettingsRefused(__('That file holds more records than one import can check.'));
                }

                $key = is_array($item) && is_string($item['key'] ?? null) ? $item['key'] : '';
                $given = is_array($item) && is_array($item['values'] ?? null) ? $item['values'] : null;

                if ($key === '' || $given === null) {
                    $rows[$recordId]['refused'][] = ['key' => $key, 'why' => __('This record has no key or no values.')];

                    continue;
                }

                if (isset($seen[$recordId][$key])) {
                    $rows[$recordId]['refused'][] = ['key' => $key, 'why' => __('The file names this record twice.')];

                    continue;
                }

                $seen[$recordId][$key] = true;
                [$values, $missing, $notFound] = $this->in($fields, $given);

                if ($missing !== []) {
                    $rows[$recordId]['refused'][] = ['key' => $key, 'why' => __('This site has no match for :names.', ['names' => implode(', ', $missing)])];

                    continue;
                }

                // A content item this site doesn't have is reported under the row and left out; the row still saves.
                if ($notFound !== []) {
                    $rows[$recordId]['notFound'][] = ['key' => $key, 'paths' => $notFound];
                }

                $found = $this->call($plugin, 'recordByKey', fn (PluginArea&TransfersRecords $data): mixed => $data->recordByKey($recordId, $key), self::CALL_BUDGET_MS);

                if (! $found['ok']) {
                    $rows[$recordId]['refused'][] = ['key' => $key, 'why' => __(':plugin couldn’t check this record. Nothing was changed.', ['plugin' => $plugin->label])];

                    continue;
                }

                $id = is_string($found['value']) ? $found['value'] : null;
                $stored = [];

                if ($id !== null) {
                    $read = $this->call($plugin, 'values', fn (PluginArea $data): mixed => $data->values($recordId, $id, AreaContexts::for($code, (string) $actorId)), self::CALL_BUDGET_MS);

                    if (! $read['ok'] || ! is_array($read['value'])) {
                        $rows[$recordId]['refused'][] = ['key' => $key, 'why' => __(':plugin couldn’t read this record. Nothing was changed.', ['plugin' => $plugin->label])];

                        continue;
                    }

                    $stored = $read['value'];
                }

                // A record that is here keeps what the file leaves out: saved without it, a field would be emptied (issue 1457).
                $kept = $id === null ? [] : array_diff_key(AreaForms::kept($fields, $stored)[0], array_flip(AreaSecrets::fieldKeys($fields)));
                $values = [...$kept, ...$values];

                try {
                    $checked = AreaForms::validated($fields, $values, $actorId, $plugin->label, $stored);
                } catch (ValidationException $refused) {
                    $rows[$recordId]['refused'][] = ['key' => $key, 'why' => (string) (collect($refused->errors())->flatten()->first() ?? __('This value isn’t valid.'))];

                    continue;
                }

                // Only the fields given: AreaForms fills the others with defaults, which would overwrite them.
                $checked = array_intersect_key($checked, $values);
                $shown = $this->out($fields, $checked);

                if ($id === null) {
                    $rows[$recordId]['new'][] = ['key' => $key, 'to' => $shown];
                    $writes[] = ['record' => $recordId, 'key' => $key, 'id' => null, 'values' => $checked];

                    continue;
                }

                $changes = [];

                foreach ($checked as $field => $value) {
                    $was = $stored[$field] ?? null;

                    if (json_encode($was) !== json_encode($value)) {
                        $changes[] = ['field' => (string) $field, 'label' => $this->labelOf($fields, (string) $field), 'from' => $this->outOne($fields, (string) $field, $was), 'to' => $shown[$field] ?? null];
                    }
                }

                if ($changes === []) {
                    $rows[$recordId]['unchanged'][] = $key;
                } else {
                    $rows[$recordId]['changed'][] = ['key' => $key, 'changes' => $changes];
                    $writes[] = ['record' => $recordId, 'key' => $key, 'id' => $id, 'values' => $checked];
                }
            }
        }

        return [
            'rows' => $rows,
            'writes' => $writes,
            'unmatched' => $unmatched,
            'leftOut' => $leftOut,
            'stamp' => $this->stamp($plugin, $records, $actorId),
        ];
    }

    /**
     * The file's records as they stand now, for the Apply check: a change since the preview changes the stamp.
     *
     * @param  array<array-key, mixed>  $records
     */
    public function stamp(AreaPlugin $plugin, array $records, ?string $actorId): string
    {
        $state = [];

        foreach ($records as $recordId => $items) {
            if (! is_array($items) || $this->declaredRecord($plugin, (string) $recordId) === null) {
                continue;
            }

            foreach ($items as $item) {
                $key = is_array($item) && is_string($item['key'] ?? null) ? $item['key'] : '';
                $found = $key === '' ? null : $this->call($plugin, 'recordByKey', fn (PluginArea&TransfersRecords $data): mixed => $data->recordByKey((string) $recordId, $key), self::CALL_BUDGET_MS);
                $id = is_string($found['value'] ?? null) ? $found['value'] : null;
                $read = $id === null ? null : $this->call($plugin, 'values', fn (PluginArea $data): mixed => $data->values((string) $recordId, $id, AreaContexts::for($plugin->code, (string) $actorId)), self::CALL_BUDGET_MS);

                $state[] = [(string) $recordId, $key, $id, $read['value'] ?? null];
            }
        }

        return hash('sha256', (string) json_encode($state, JSON_THROW_ON_ERROR));
    }

    /**
     * Throws unless the person may save these records: the area's permission, the plugin running. Called before any write, so a refusal writes nothing.
     *
     * @param  list<array{record: string, key: string, id: string|null, values: array<string, mixed>}>  $writes
     *
     * @throws AuthorizationException
     */
    public function assertWritable(string $code, string $actorId, array $writes): void
    {
        if ($writes === []) {
            return;
        }

        $person = app(Actors::class)->find($actorId);
        $plugin = $this->areas->find($code);

        if ($person === null || $plugin === null || $plugin->data === null || ! $person->can($plugin->ability())) {
            throw new AuthorizationException(__('Not permitted.'));
        }
    }

    /**
     * Saves each row through SavePluginRecord, one at a time: a row the plugin refuses is named and the rest still save.
     *
     * @param  list<array{record: string, key: string, id: string|null, values: array<string, mixed>}>  $writes
     *
     * @return array{applied: int, refused: list<string>}
     */
    public function apply(string $code, array $writes, string $actorId): array
    {
        $applied = 0;
        $refused = [];

        foreach ($writes as $write) {
            try {
                app(SavePluginRecord::class)->execute(new SavePluginRecordInput($code, $write['record'], $write['id'], $write['values'], $actorId));
                $applied++;
            } catch (ValidationException $failure) {
                $refused[] = (string) (collect($failure->errors())->flatten()->first() ?? __('This record couldn’t be saved.'));
            }
        }

        return ['applied' => $applied, 'refused' => $refused];
    }

    /**
     * @return array{id: string, label: string, plural: string, titleField: string, sections: list<array<string, mixed>>, statistics: list<array<string, mixed>>, transfer: string|null}|null
     */
    private function declaredRecord(AreaPlugin $plugin, string $recordId): ?array
    {
        $record = $plugin->area->record($recordId);

        return $record !== null && $record['transfer'] !== null && $plugin->data instanceof TransfersRecords ? $record : null;
    }

    /**
     * The values as the file holds them: a person by email, a term by slug, anything else as stored; a secret never.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $values
     *
     * @return array<string, mixed>
     */
    private function out(array $fields, array $values): array
    {
        $out = [];

        foreach ($fields as $field) {
            $key = (string) $field['key'];

            if ($field['type'] !== 'secret' && array_key_exists($key, $values)) {
                $out[$key] = $this->outOne($fields, $key, $values[$key]);
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function outOne(array $fields, string $key, mixed $value): mixed
    {
        $field = array_find($fields, fn (array $found): bool => $found['key'] === $key);

        if ($field === null) {
            return $value;
        }

        if ($field['type'] === 'person') {
            $email = fn (mixed $id): string => is_scalar($id) && (string) $id !== '' ? (string) User::query()->whereKey((int) $id)->value('email') : '';
            $emails = $field['multiple'] === true ? array_map($email, (array) $value) : [$email($value)];
            $emails = array_values(array_filter($emails, fn (string $one): bool => $one !== ''));

            return $field['multiple'] === true ? $emails : ($emails[0] ?? '');
        }

        if ($field['type'] === 'items') {
            $ids = array_values(array_filter((array) $value, is_string(...)));
            $paths = DB::table('paths')->where('target_type', 'content')->whereIn('target_id', $ids)->where('is_current', true)->pluck('path', 'target_id');

            return array_map(fn (string $id): array => ['id' => $id, 'path' => isset($paths[$id]) ? (string) $paths[$id] : null], $ids);
        }

        if ($field['type'] === 'terms') {
            $ids = array_values(array_filter((array) $value, is_string(...)));
            $slugs = DB::table('terms')->whereIn('id', $ids)->pluck('slug', 'id');

            return array_values(array_filter(array_map(fn (string $id): ?string => isset($slugs[$id]) ? (string) $slugs[$id] : null, $ids), is_string(...)));
        }

        return $value;
    }

    /**
     * The file’s values turned back into this site’s: an email to a person’s id, a slug to a term’s id, a content item to this site’s id by its id, else by its address path. Names with no match come back in the list, and the value is left out. An item with no match is left out of the row and listed by its path; the row still saves.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $given
     *
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>}
     */
    private function in(array $fields, array $given): array
    {
        $values = [];
        $missing = [];
        $notFound = [];

        foreach ($fields as $field) {
            $key = (string) $field['key'];

            if ($field['type'] === 'secret' || ! array_key_exists($key, $given)) {
                continue;
            }

            $raw = $given[$key];

            if ($field['type'] === 'person') {
                $ids = [];

                foreach ($field['multiple'] === true ? (array) $raw : [$raw] as $email) {
                    if (! is_string($email) || $email === '') {
                        continue;
                    }

                    $id = User::query()->where('email', $email)->value('id');

                    if ($id === null) {
                        $missing[] = $email;
                    } else {
                        $ids[] = (string) $id;
                    }
                }

                $values[$key] = $field['multiple'] === true ? $ids : ($ids[0] ?? '');
            } elseif ($field['type'] === 'items') {
                $ids = [];

                foreach (is_array($raw) ? $raw : [] as $one) {
                    $id = is_array($one) && is_string($one['id'] ?? null) ? $one['id'] : (is_string($one) ? $one : '');
                    $path = is_array($one) && is_string($one['path'] ?? null) ? $one['path'] : '';
                    $found = $this->itemOnSite($id, $path);

                    if ($found === null) {
                        $notFound[] = $path !== '' ? $path : $id;
                    } else {
                        $ids[] = $found;
                    }
                }

                if ($ids !== [] || $notFound === []) {
                    $values[$key] = $ids;
                }
            } elseif ($field['type'] === 'terms') {
                $slugs = array_values(array_filter((array) $raw, is_string(...)));
                $found = DB::table('terms')->where('taxonomy', $field['taxonomy'])->whereIn('slug', $slugs)->pluck('id', 'slug');
                $ids = [];

                foreach ($slugs as $slug) {
                    if (isset($found[$slug])) {
                        $ids[] = (string) $found[$slug];
                    } else {
                        $missing[] = $slug;
                    }
                }

                $values[$key] = $ids;
            } else {
                $values[$key] = $raw;
            }
        }

        return [$values, $missing, $notFound];
    }

    /**
     * This site’s id for a content item named by its id, else by its address path (the paths table, current or earlier); null when neither is here.
     */
    private function itemOnSite(string $id, string $path): ?string
    {
        if ($id !== '' && DB::table('contents')->where('id', $id)->whereNull('deleted_at')->exists()) {
            return $id;
        }

        if ($path === '') {
            return null;
        }

        $target = DB::table('paths')->where('target_type', 'content')->where('path', $path)->value('target_id');

        return is_string($target) ? $target : null;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     *
     * @return list<string>
     */
    private function secretKeys(array $fields): array
    {
        return array_values(array_map(fn (array $field): string => (string) $field['key'], array_filter($fields, fn (array $field): bool => $field['type'] === 'secret')));
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function labelOf(array $fields, string $key): string
    {
        return (string) (array_find($fields, fn (array $field): bool => $field['key'] === $key)['label'] ?? $key);
    }

    /**
     * Calls the plugin under the budget; ok false when it threw, ran over or isn't a records plugin. The fault is recorded, never shown.
     *
     * @param  Closure(PluginArea&TransfersRecords): mixed  $call
     *
     * @return array{ok: bool, value: mixed}
     */
    private function call(AreaPlugin $plugin, string $what, Closure $call, int $budgetMs): array
    {
        if (! $plugin->data instanceof TransfersRecords) {
            return ['ok' => false, 'value' => null];
        }

        $started = $this->clock->nanoseconds();

        try {
            $value = $call($plugin->data);
        } catch (Throwable $failure) {
            $this->fault($plugin, $failure);

            return ['ok' => false, 'value' => null];
        }

        $took = $this->clock->nanoseconds() - $started;

        if ($took > $budgetMs * 1_000_000) {
            $this->fault($plugin, new AreaTooSlow($what, intdiv($took, 1_000_000)));

            return ['ok' => false, 'value' => null];
        }

        return ['ok' => true, 'value' => $value];
    }

    private function fault(AreaPlugin $plugin, Throwable $failure): void
    {
        try {
            $this->faults->record($plugin->name, "{$plugin->name}#area", TransfersRecords::class, $failure);
        } catch (Throwable) {
            // A fault that can't be recorded never stops the file.
        }
    }
}
