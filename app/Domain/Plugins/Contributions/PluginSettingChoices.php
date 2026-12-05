<?php

/**
 * Asks a plugin for the switches of one of its switches settings, each time
 * its settings page opens (issue 585): within CALL_BUDGET_MS, at most
 * MOST_CHOICES, labels as plain text. One that throws, runs over or answers
 * the wrong shape gives no switches, and the fault is recorded under the
 * plugin.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Contributions;

use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginRecords;
use RuntimeException;
use Teme\Contracts\Settings\OffersSettingChoices;
use Teme\Contracts\Settings\SettingChoice;
use Throwable;

/**
 * Asks the enabled plugin that owns a settings group for one switches
 * setting's switches, and checks what it gives.
 */
final readonly class PluginSettingChoices
{
    /** How long a plugin has to answer. */
    public const int CALL_BUDGET_MS = 500;

    /** The most switches one setting may list. */
    public const int MOST_CHOICES = 100;

    public function __construct(
        private PluginRecords $records,
        private LoadedPlugins $loaded,
        private ColumnClock $clock,
        private ListenerFaults $faults,
    ) {}

    /**
     * The switches of one setting of a plugin's group (`plugin.{code}`), in
     * the order shown, each value once: none for a group that isn't an
     * enabled plugin's, or a plugin that doesn't offer them or failed to.
     *
     * @return list<array{value: string, label: string, note: string|null, unavailable: string|null}>
     */
    public function for(string $group, string $key): array
    {
        if (! str_starts_with($group, 'plugin.')) {
            return [];
        }

        $code = substr($group, strlen('plugin.'));
        $record = array_values(array_filter($this->records->enabled(), fn ($row): bool => $row->code === $code))[0] ?? null;
        $running = $record === null ? null : ($this->loaded->running()[$record->name] ?? null);

        if ($record === null || ! $running instanceof OffersSettingChoices) {
            return [];
        }

        $started = $this->clock->nanoseconds();

        try {
            $given = $this->answer($running, $key);
        } catch (Throwable $failure) {
            $this->fault($record->name, $failure);

            return [];
        }

        $took = intdiv($this->clock->nanoseconds() - $started, 1_000_000);

        if ($took > self::CALL_BUDGET_MS) {
            $this->fault($record->name, new RuntimeException("The switches of {$key} took {$took} ms, over the ".self::CALL_BUDGET_MS.' ms they have.'));

            return [];
        }

        $choices = [];
        $seen = [];
        $refused = ! is_array($given);

        foreach (is_array($given) ? $given : [] as $choice) {
            if (! $choice instanceof SettingChoice) {
                $refused = true;

                continue;
            }

            $value = mb_substr(trim(strip_tags($choice->value)), 0, 191);
            $label = mb_substr(trim(strip_tags($choice->label)), 0, 120);

            if ($value === '' || $label === '' || isset($seen[$value])) {
                continue;
            }

            $seen[$value] = true;
            $choices[] = [
                'value' => $value,
                'label' => $label,
                'note' => self::words($choice->note, 60),
                'unavailable' => self::words($choice->unavailable, 200),
            ];

            if (count($choices) === self::MOST_CHOICES) {
                break;
            }
        }

        if ($refused) {
            $this->fault($record->name, new RuntimeException("The switches of {$key} answered with the wrong shape."));
        }

        return $choices;
    }

    /**
     * What the plugin answers, untyped: it is checked by the caller, whatever
     * the interface says it returns.
     */
    private function answer(OffersSettingChoices $plugin, string $key): mixed
    {
        return $plugin->settingChoices($key);
    }

    /** Optional words as plain text, cut to $most characters; null for none. */
    private static function words(?string $words, int $most): ?string
    {
        $plain = $words === null ? '' : mb_substr(trim(strip_tags($words)), 0, $most);

        return $plain === '' ? null : $plain;
    }

    private function fault(string $name, Throwable $failure): void
    {
        try {
            $this->faults->record($name, "{$name}#setting-choices", OffersSettingChoices::class, $failure);
        } catch (Throwable) {
            // A fault that can't be recorded never stops the settings page.
        }
    }
}
