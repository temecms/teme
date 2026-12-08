<?php

/**
 * A plugin's settings to and from a file (issue 966): the export of every
 * declared setting except secrets, and the reading of such a file into a
 * preview of what applying it would change. Writes nothing; applying is
 * UpdateSettings, as the settings page's own save is.
 *
 * @package Teme
 * @since   next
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
    /** The largest file Teme reads, in bytes. */
    public const int MOST_BYTES = 1_048_576;

    public function __construct(
        private SettingsRegistry $registry,
        private SettingsReader $settings,
        private PluginVersions $versions,
    ) {}

    /**
     * The file to export: the plugin, its version, every declared setting but the secrets, and the keys left out.
     *
     * @return array{teme: string, plugin: string, version: string, settings: array<string, mixed>, leftOut: list<string>}|null null when the plugin has no settings group
     */
    public function export(string $code): ?array
    {
        $group = $this->registry->find("plugin.{$code}");

        if ($group === null) {
            return null;
        }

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

        return [
            'teme' => (string) config('teme.version'),
            'plugin' => $code,
            'version' => $this->versions->of($code),
            'settings' => $settings,
            'leftOut' => $leftOut,
        ];
    }

    /**
     * What the plugin's settings page needs to draw Export settings and Import settings: their addresses, and whether the page shows the two actions itself (the plugin may place them in its own screens instead, with `settingsTransfer.onSettingsPage`). Null for a group that isn't a plugin's own with settings.
     *
     * @return array{export: string, preview: string, apply: string, onPage: bool}|null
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
     *     values: array<string, mixed>
     * } `values` are the settings to apply, as the settings page's save takes them
     *
     * @throws PluginSettingsRefused
     */
    public function preview(string $code, string $json): array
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

        if (! is_array($file) || ! is_string($file['plugin'] ?? null) || ! is_string($file['version'] ?? null) || ! is_array($file['settings'] ?? null) || (array_is_list($file['settings']) && $file['settings'] !== [])) {
            throw new PluginSettingsRefused(__('That isn’t a settings file from a plugin: it needs "plugin", "version" and "settings".'));
        }

        if ($file['plugin'] !== $code) {
            throw new PluginSettingsRefused(__('That file holds the settings of :other, not of this plugin.', ['other' => $file['plugin']]));
        }

        $installed = $this->versions->of($code);

        if ($this->major($file['version']) > $this->major($installed)) {
            throw new PluginSettingsRefused(__('That file is from version :file of this plugin, which is newer than the installed :installed. Update the plugin first.', ['file' => $file['version'], 'installed' => $installed]));
        }

        $current = $this->settings->group($group->key);
        $overrides = SettingsGroupRecord::query()->whereKey($group->key)->first()?->overrides ?? [];
        $apply = [];
        $new = [];
        $changed = [];
        $unchanged = [];
        $unmatched = [];
        $problems = [];
        $secrets = [];

        foreach ($file['settings'] as $key => $raw) {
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
