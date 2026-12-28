<?php

/**
 * The write-only secret fields of a plugin's area forms: core keeps each
 * value in the plugin's encrypted secret store under `area_{record}_{field}_{id}`,
 * hands the plugin's save only whether one is set, and shows a person only
 * who saved it and when, never the value. Called from the area's Operations,
 * inside their transaction.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Area;

use App\Domain\Plugins\Operations\ChangePluginSecret;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Users\Actors;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AreaSecrets
{
    /** The prefix of an area secret's key in the plugin's store (without the store's own prefix). */
    public const string KEY_PREFIX = 'area_';

    /** The prefix of the note kept beside each secret: who saved it and when. */
    public const string NOTE_PREFIX = 'areanote_';

    /** The longest a secret's value may be, in bytes: as a free secret. */
    public const int MOST_BYTES = ChangePluginSecret::MOST_BYTES;

    /** The most area secrets a plugin keeps, apart from its 100 free secrets. */
    public const int MOST_KEYS = 2_000;

    /**
     * A record's secret name, as the plugin reads it with PluginSecretStore::get(): each part reduced to lower-case letters, digits and underscores.
     */
    public static function key(string $record, string $field, string $id): string
    {
        $part = fn (string $text): string => trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower($text)), '_');

        return self::KEY_PREFIX.$part($record).'_'.$part($field).'_'.$part($id);
    }

    /**
     * The keys of a form's secret fields.
     *
     * @param  list<array<string, mixed>>  $fields
     *
     * @return list<string>
     */
    public static function fieldKeys(array $fields): array
    {
        return array_values(array_map(fn (array $field): string => (string) $field['key'], array_filter($fields, fn (array $field): bool => ($field['type'] ?? null) === 'secret')));
    }

    /**
     * What each secret field is now for a record: whether one is set, and when and by whom it was saved.
     *
     * @param  list<array<string, mixed>>  $fields
     *
     * @return array<string, array{set: bool, savedAt: string|null, savedBy: string|null}>
     */
    public static function status(string $code, string $record, string $id, array $fields): array
    {
        $kept = self::kept($code);
        $status = [];

        foreach (self::fieldKeys($fields) as $field) {
            $key = self::key($record, $field, $id);

            if (self::anothers($kept, $key, $id)) {
                $status[$field] = ['set' => false, 'savedAt' => null, 'savedBy' => null];

                continue;
            }

            $note = json_decode((string) ($kept[self::noteName($key)] ?? ''), true);
            $by = is_array($note) && is_scalar($note['by'] ?? null) ? app(Actors::class)->find((string) $note['by']) : null;

            $status[$field] = [
                'set' => array_key_exists(ChangePluginSecret::PREFIX.$key, $kept),
                'savedAt' => is_array($note) && is_string($note['at'] ?? null) ? $note['at'] : null,
                'savedBy' => $by?->name,
            ];
        }

        return $status;
    }

    /**
     * Applies each secret field's action to a saved record, in the caller's transaction, and returns the values it generated, by field key, to show once.
     *
     * @param  array<string, array{action: string, value: string|null}>  $actions  by field key; only fields that were acted on
     * @param  array<string, int>  $lengths  a field's generated length, by key
     *
     * @return array<string, string>
     */
    public static function apply(string $code, string $record, string $id, array $actions, array $lengths, string $actorId): array
    {
        if ($actions === []) {
            return [];
        }

        $group = SettingsGroupRecord::query();
        $group->insertOrIgnore(['group_key' => "plugin.{$code}", 'overrides' => '{}', 'version' => 0]);

        $row = SettingsGroupRecord::query()->lockForUpdate()->findOrFail("plugin.{$code}");
        $secrets = $row->secrets ?? [];
        $generated = [];

        foreach ($actions as $field => $action) {
            $key = self::key($record, $field, $id);
            $stored = ChangePluginSecret::PREFIX.$key;
            $note = self::noteName($key);

            // Two ids can reduce to one name, which plugins read by: the first keeps it, and the other is told (issue 1592).
            if (self::anothers($secrets, $key, $id)) {
                if ($action['action'] === 'remove') {
                    continue;
                }

                throw ValidationException::withMessages(["values.{$field}" => __('Another record’s ID is too much like this one’s, so its secret is kept under the same name. Give one of them a different ID.')]);
            }

            if ($action['action'] === 'remove') {
                unset($secrets[$stored], $secrets[$note]);

                continue;
            }

            $value = $action['action'] === 'generate' ? Str::random($lengths[$field] ?? 32) : (string) $action['value'];

            if ($action['action'] === 'generate') {
                $generated[$field] = $value;
            }

            $secrets[$stored] = $value;
            $secrets[$note] = (string) json_encode(['at' => now()->toIso8601String(), 'by' => $actorId, 'id' => $id]);
        }

        $row->secrets = $secrets === [] ? null : $secrets;
        $row->save();

        return $generated;
    }

    /**
     * Removes every secret of the given records, for the form's secret fields.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  list<string>  $ids
     */
    public static function forget(string $code, string $record, array $ids, array $fields): void
    {
        $row = SettingsGroupRecord::query()->lockForUpdate()->find("plugin.{$code}");

        if ($row === null || ! is_array($row->secrets)) {
            return;
        }

        $secrets = $row->secrets;

        foreach ($ids as $id) {
            foreach (self::fieldKeys($fields) as $field) {
                $key = self::key($record, $field, $id);

                if (! self::anothers($secrets, $key, $id)) {
                    unset($secrets[ChangePluginSecret::PREFIX.$key], $secrets[self::noteName($key)]);
                }
            }
        }

        if ($secrets !== $row->secrets) {
            $row->secrets = $secrets === [] ? null : $secrets;
            $row->save();
        }
    }

    /**
     * Whether a plugin already holds as many area secrets as it may, not counting the one a save may replace.
     */
    public static function full(string $code, string $key): bool
    {
        $kept = self::kept($code);
        $prefix = ChangePluginSecret::PREFIX.self::KEY_PREFIX;
        $count = count(array_filter(array_keys($kept), fn (string $name): bool => str_starts_with($name, $prefix)));

        return ! array_key_exists(ChangePluginSecret::PREFIX.$key, $kept) && $count >= self::MOST_KEYS;
    }

    /**
     * Whether a key of the plugin's store belongs to its area secrets, which don't count toward its 100 free secrets.
     */
    public static function isAreaKey(string $storedName): bool
    {
        return str_starts_with($storedName, ChangePluginSecret::PREFIX.self::KEY_PREFIX)
            || str_starts_with($storedName, ChangePluginSecret::PREFIX.self::NOTE_PREFIX);
    }

    /** The stored name of the note beside a secret. */
    private static function noteName(string $key): string
    {
        return ChangePluginSecret::PREFIX.self::NOTE_PREFIX.substr($key, strlen(self::KEY_PREFIX));
    }

    /**
     * Whether the secret under this name was saved for another record, whose
     * id reduces to the same name. A note from before 4.12.1 names no record,
     * and is taken for this one's.
     *
     * @param  array<string, string>  $kept
     */
    private static function anothers(array $kept, string $key, string $id): bool
    {
        $note = json_decode((string) ($kept[self::noteName($key)] ?? ''), true);

        return is_array($note) && is_string($note['id'] ?? null) && $note['id'] !== $id;
    }

    /**
     * @return array<string, string>
     */
    private static function kept(string $code): array
    {
        return SettingsGroupRecord::query()->find("plugin.{$code}")->secrets ?? [];
    }
}
