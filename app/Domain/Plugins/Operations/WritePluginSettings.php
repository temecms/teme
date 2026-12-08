<?php

/**
 * Saves a plugin's own settings for the person its work runs for
 * (docs/proposals/plugin-sockets-1.md): that person must manage plugins and
 * the plugin must be enabled. Only declared, non-secret, non-address values
 * are written, by the group's own rules and checks, recorded as through the
 * plugin. No elevation: the person isn't present.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Doors\ImportWindow;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\WritePluginSettingsInput;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Settings\SettingRules;
use App\Domain\Settings\SettingsCheck;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingType;

final class WritePluginSettings extends BaseOperation
{
    /** The setting types a plugin may write for itself. */
    public const array WRITABLE = [
        SettingType::Text,
        SettingType::Textarea,
        SettingType::Number,
        SettingType::Boolean,
        SettingType::Select,
        SettingType::MultiSelect,
        SettingType::Email,
        SettingType::Color,
    ];

    public function __construct(
        private readonly Actors $actors,
        private readonly SettingsRegistry $registry,
        private readonly SettingsWriter $writer,
        private readonly Container $container,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var WritePluginSettingsInput $input */
        $person = $this->actors->find($input->actorId);
        $enabled = PluginRecord::query()
            ->where('code', $input->code)
            ->where('state', PluginRecord::ENABLED)
            ->exists();

        if ($person === null || ! $person->can(PluginAccess::MANAGE) || ! $enabled) {
            throw new AuthorizationException(__('Not permitted to change these settings.'));
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var WritePluginSettingsInput $input */
        $group = $this->group($input->code);
        $problems = [];

        foreach (array_keys($input->values) as $key) {
            $setting = $group->setting((string) $key);

            // A repeater only when none of its fields is code: a plugin never writes code that asks for scripts (docs/plans/plugin-sockets-2.md, A5).
            // While its importer runs, code that asks for no scripts is fine too, and so is a secret (issue 463).
            $importing = app(ImportWindow::class)->isOpen();
            $repeater = $setting?->type === SettingType::Repeater
                && ! array_any($setting->fields, fn (Setting $field): bool => $field->type === SettingType::Code && ($field->scripts || ! $importing));
            $secret = $importing && $setting?->type === SettingType::Secret;

            if ($secret && (! is_string($input->values[$key]) || $input->values[$key] === '' || strlen($input->values[$key]) > 4096)) {
                $problems["values.{$key}"] = __('A secret is text of 1 to 4 KB.');
            }

            if ($setting !== null && ! $repeater && ! $secret && ! in_array($setting->type, self::WRITABLE, true)) {
                $problems["values.{$key}"] = $setting->type === SettingType::Person
                    ? __('A plugin can’t choose a person for itself.')
                    : __('A plugin can’t write its own :type settings.', ['type' => $setting->type->value]);
            }
        }

        // The checks a part adds to this group, as UpdateSettings asks them.
        foreach ($this->container->tagged(SettingsCheck::TAG) as $check) {
            if ($check instanceof SettingsCheck && $check->group() === $group->key) {
                $problems += $check->problems($input->values);
            }
        }

        SettingRules::validateValues($group, $this->plain($group, $input->values), $problems);
    }

    protected function perform(OperationInput $input): int
    {
        /** @var WritePluginSettingsInput $input */
        // The writer locks the group's row and reads its version under the
        // lock; a plugin has no form opened on an older version to compare.
        $group = $this->group($input->code);
        $secrets = $this->secrets($group, $input->values);

        return $this->writer->write(new SettingsWrite(
            group: $group->key,
            values: $this->plain($group, $input->values),
            secrets: $secrets,
            actorId: $input->actorId,
            origin: "plugin:{$input->code}",
        ));
    }

    /**
     * The values that are not secrets: a secret is stored as one, never as a value (issue 463).
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, mixed>
     */
    private function plain(SettingsGroup $group, array $values): array
    {
        return array_filter($values, fn (mixed $value, int|string $key): bool => ! $this->isSecret($group, (string) $key), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The secrets among the values, for an importer only: key => the new secret.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, string>
     */
    private function secrets(SettingsGroup $group, array $values): array
    {
        $secrets = [];

        foreach ($values as $key => $value) {
            if ($this->isSecret($group, (string) $key) && is_string($value)) {
                $secrets[(string) $key] = $value;
            }
        }

        return $secrets;
    }

    private function isSecret(SettingsGroup $group, string $key): bool
    {
        return $group->setting($key)?->type === SettingType::Secret;
    }

    private function group(string $code): SettingsGroup
    {
        return $this->registry->find("plugin.{$code}")
            ?? throw ValidationException::withMessages(['values' => __('This setting does not exist.')]);
    }
}
