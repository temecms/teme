<?php

/**
 * A plugin's settings to and from a file (issue 966): the export of every
 * declared setting except secrets, and the reading of such a file into a
 * preview of what applying it would change. Writes nothing; applying is
 * UpdateSettings, as the settings page's own save is.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Transfer;

use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingRules;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Settings\SettingType;
use Throwable;

final readonly class PluginSettingsFile
{
    /** The largest file Teme reads, in bytes, and so the largest it writes. */
    public const int MOST_BYTES = 5_242_880;

    public function __construct(
        private SettingsRegistry $registry,
        private SettingsReader $settings,
        private PluginVersions $versions,
        private PluginRecordFile $records,
    ) {}

    /**
     * The file to export: the plugin, its version, and what $include asks for: its declared settings but the secrets, and the keys left out (`settings`, `both`), its declared records but the secrets (`both`, `records`). Null when the plugin has no settings group.
     *
     * @param  'settings'|'both'|'records'  $include
     *
     * @return array<string, mixed>|null
     *
     * @throws PluginSettingsRefused when a declared record can't be exported
     */
    public function export(string $code, string $include = 'settings'): ?array
    {
        $group = $this->registry->find("plugin.{$code}");

        if ($group === null) {
            return null;
        }

        $file = [
            'teme' => (string) config('teme.version'),
            'plugin' => $code,
            'version' => $this->versions->of($code),
        ];

        if (in_array($include, ['settings', 'both'], true)) {
            $values = $this->settings->group($group->key);
            $settings = [];
            $leftOut = [];

            foreach ($group->settings as $setting) {
                if ($setting->type === SettingType::Secret) {
                    $leftOut[] = $setting->key;

                    continue;
                }

                $settings[$setting->key] = $this->out($setting, $values[$setting->key] ?? $setting->default);
            }

            $file['settings'] = $settings;
            $file['leftOut'] = $leftOut;
        }

        if (in_array($include, ['both', 'records'], true)) {
            $records = $this->records->export($code);
            $file['records'] = $records['records'];
            $file['recordsLeftOut'] = $records['leftOut'];
        }

        return $file;
    }

    /**
     * The exported file as text: laid out to be read, or in one line when
     * only that fits what another site's import takes (issue 1600).
     *
     * @param  array<string, mixed>  $file
     *
     * @throws PluginSettingsRefused when it is too large even so
     *
     * @since 5.0.0
     */
    public static function text(array $file): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

        foreach ([JSON_PRETTY_PRINT | $flags, $flags] as $layout) {
            $text = json_encode($file, $layout)."\n";

            if (strlen($text) <= self::MOST_BYTES) {
                return $text;
            }
        }

        throw new PluginSettingsRefused(__('The file would be larger than :size MB, the most another site’s import takes. Nothing was exported.', ['size' => intdiv(self::MOST_BYTES, 1_048_576)]));
    }

    /**
     * What the plugin's settings page needs to draw Export settings and Import settings: their addresses, and whether the page shows the two actions itself (the plugin may place them in its own screens instead, with `settingsTransfer.onSettingsPage`). Null for a group that isn't a plugin's own with settings.
     *
     * @return array{export: string, preview: string, apply: string, onPage: bool, records: list<array{label: string, plural: string}>}|null
     */
    public function placement(string $group): ?array
    {
        if (! str_starts_with($group, 'plugin.') || $this->registry->find($group) === null) {
            return null;
        }

        $code = substr($group, strlen('plugin.'));
        $declared = $this->versions->contributes($code)['settingsTransfer'] ?? [];

        return [
            'export' => route('settings.transfer.export', ['code' => $code], false),
            'preview' => route('settings.transfer.preview', ['code' => $code], false),
            'apply' => route('settings.transfer.apply', ['code' => $code], false),
            'onPage' => ! is_array($declared) || ($declared['onSettingsPage'] ?? true) !== false,
            'records' => array_map(fn (array $record): array => ['label' => $record['label'], 'plural' => $record['plural']], $this->records->declared($code)),
        ];
    }

    /**
     * What applying a file would change, or why Teme won't read it.
     *
     * @return array{
     *     version: int,
     *     file: array{plugin: string, version: string},
     *     new: list<array{key: string, label: string, to: mixed}>,
     *     changed: list<array{key: string, label: string, from: mixed, to: mixed}>,
     *     unchanged: list<array{key: string, label: string}>,
     *     unmatched: list<array{key: string, label: string, names: list<string>}>,
     *     leftOut: list<string>,
     *     values: array<string, mixed>,
     *     hasSettings: bool,
     *     records: array{rows: array<string, array<string, mixed>>, writes: list<array<string, mixed>>, unmatched: list<array{record: string, names: list<string>}>, leftOut: array<string, list<string>>, stamp: string}|null
     * } `values` are the settings to apply, as the settings page's save takes them; `records` is null when the file holds none
     *
     * @throws PluginSettingsRefused
     */
    public function preview(string $code, string $json, ?string $actorId = null): array
    {
        $group = $this->registry->find("plugin.{$code}") ?? throw new PluginSettingsRefused(__('This plugin has no settings.'));

        if (strlen($json) > self::MOST_BYTES) {
            throw new PluginSettingsRefused(__('That file is too large to be a plugin’s settings.'));
        }

        try {
            $file = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new PluginSettingsRefused(__('That isn’t a settings file: it isn’t valid JSON.'));
        }

        $hasSettings = is_array($file['settings'] ?? null);
        $hasRecords = is_array($file['records'] ?? null);

        if (! is_array($file) || ! is_string($file['plugin'] ?? null) || ! is_string($file['version'] ?? null) || (! $hasSettings && ! $hasRecords) || ($hasSettings && array_is_list($file['settings']) && $file['settings'] !== []) || (array_key_exists('records', $file) && ! $hasRecords)) {
            throw new PluginSettingsRefused(__('That isn’t a settings file from a plugin: it needs "plugin", "version" and "settings" or "records".'));
        }

        if ($file['plugin'] !== $code) {
            throw new PluginSettingsRefused(__('That file holds the settings of :other, not of this plugin.', ['other' => $file['plugin']]));
        }

        $installed = $this->versions->of($code);

        if ($this->major($file['version']) > $this->major($installed)) {
            throw new PluginSettingsRefused(__('That file is from version :file of this plugin, which is newer than the installed :installed. Update the plugin first.', ['file' => $file['version'], 'installed' => $installed]));
        }

        $current = $this->settings->group($group->key);
        $overrides = SettingsGroupRecord::query()->find($group->key)->overrides ?? [];
        $apply = [];
        $new = [];
        $changed = [];
        $unchanged = [];
        $unmatched = [];
        $problems = [];
        $secrets = [];

        foreach ($hasSettings ? $file['settings'] : [] as $key => $raw) {
            $setting = $group->setting((string) $key);

            if ($setting === null) {
                // A key this version of the plugin doesn't declare: told, never applied.
                $unmatched[] = ['key' => (string) $key, 'label' => (string) $key, 'names' => [__('not a setting of this plugin')]];

                continue;
            }

            if ($setting->type === SettingType::Secret) {
                $secrets[] = $setting->key;

                continue;
            }

            [$value, $missing] = $this->in($group, $setting, $raw);

            if ($missing !== []) {
                $unmatched[] = ['key' => $setting->key, 'label' => $setting->label, 'names' => $missing];

                continue;
            }

            try {
                SettingRules::validateValues($group, [$setting->key => $value]);
            } catch (ValidationException $refused) {
                $problems[$setting->key] = (string) (collect($refused->errors())->flatten()->first() ?? __('This value isn’t valid.'));

                continue;
            }

            $value = SettingRules::normalise($setting, $value);
            $was = array_key_exists($setting->key, $current) ? SettingRules::normalise($setting, $current[$setting->key]) : $setting->default;

            if ($value === $was) {
                $unchanged[] = ['key' => $setting->key, 'label' => $setting->label];

                continue;
            }

            $apply[$setting->key] = $value;

            if (array_key_exists($setting->key, $overrides)) {
                $changed[] = ['key' => $setting->key, 'label' => $setting->label, 'from' => $this->out($setting, $was), 'to' => $this->out($setting, $value)];
            } else {
                $new[] = ['key' => $setting->key, 'label' => $setting->label, 'to' => $this->out($setting, $value)];
            }
        }

        if ($problems !== []) {
            $first = array_key_first($problems);

            throw new PluginSettingsRefused(__('The file’s value for “:key” isn’t valid: :why', ['key' => $first, 'why' => $problems[$first]]));
        }

        return [
            'version' => (int) (SettingsGroupRecord::query()->whereKey($group->key)->value('version') ?? 0),
            'file' => ['plugin' => $file['plugin'], 'version' => $file['version']],
            'new' => $new,
            'changed' => $changed,
            'unchanged' => $unchanged,
            'unmatched' => $unmatched,
            'leftOut' => array_values(array_unique([...$secrets, ...$this->secretKeys($group)])),
            'values' => $apply,
            'hasSettings' => $hasSettings,
            'records' => $hasRecords ? $this->records->preview($code, $file['records'], $actorId) : null,
        ];
    }

    /**
     * The value as the file holds it: a person by their email, anything else as stored.
     */
    private function out(Setting $setting, mixed $value): mixed
    {
        if ($setting->type !== SettingType::Person) {
            return $value;
        }

        $email = fn (mixed $id): ?string => is_scalar($id) && (string) $id !== '' ? User::query()->whereKey((int) $id)->value('email') : null;

        return $setting->multiple
            ? array_values(array_filter(array_map($email, (array) $value), is_string(...)))
            : ($email($value) ?? '');
    }

    /**
     * The value as Teme stores it, and the names in the file that match nothing here: a person's email, a term's slug or a content type's key this site doesn't have.
     *
     * @return array{0: mixed, 1: list<string>}
     */
    private function in(SettingsGroup $group, Setting $setting, mixed $raw): array
    {
        $missing = [];

        if ($setting->type === SettingType::Person) {
            $ids = [];

            foreach ($setting->multiple ? (array) $raw : [$raw] as $email) {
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

            return [$setting->multiple ? $ids : ($ids[0] ?? ''), $missing];
        }

        if (in_array($setting->type, [SettingType::Term, SettingType::ContentType], true)) {
            foreach ($setting->multiple ? (array) $raw : [$raw] as $name) {
                if (! is_string($name) || $name === '') {
                    continue;
                }

                try {
                    SettingRules::validateValues($group, [$setting->key => $setting->multiple ? [$name] : $name]);
                } catch (ValidationException) {
                    $missing[] = $name;
                }
            }
        }

        return [$raw, $missing];
    }

    /**
     * @return list<string>
     */
    private function secretKeys(SettingsGroup $group): array
    {
        return array_values(array_map(fn (Setting $setting): string => $setting->key, array_filter($group->settings, fn (Setting $setting): bool => $setting->type === SettingType::Secret)));
    }

    private function major(string $version): int
    {
        return (int) explode('.', ltrim($version, 'vV'))[0];
    }
}
