<?php

/**
 * Turns several plugins on or off (issue 1373), each through its own
 * Operation: one another needs goes off after it and comes on before it. One
 * that can't be switched is left, with why, and the others go on. Turning on
 * never agrees to anything new: only a plugin that asks for what was agreed
 * to before comes on.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Switched array{done: list<string>, left: array<string, string>}
 */
final readonly class PluginSwitches
{
    public function __construct(
        private PluginRegistry $registry,
        private Dependencies $dependencies,
    ) {}

    /**
     * @param  list<string>  $names
     *
     * @return Switched
     */
    public function on(array $names, string $actorId): array
    {
        $records = PluginRecord::query()->whereIn('name', $names)->where('state', PluginRecord::DISABLED)->orderBy('name')->get()->all();
        $result = ['done' => [], 'left' => []];

        foreach (array_diff($names, PluginRecord::query()->whereIn('name', $names)->pluck('name')->all()) as $new) {
            $result['left'][$this->label($new)] = __('read what it asks to do first, then turn it on.');
        }

        foreach ($this->dependencies->ordered($records) as $record) {
            $manifest = $this->registry->find($record->name)?->manifest;

            if ($manifest === null || ! Consent::covers($record->consent, $manifest)) {
                $result['left'][$this->label($record->name)] = __('read what it asks to do first, then turn it on.');

                continue;
            }

            try {
                app(EnablePlugin::class)->execute(new EnablePluginInput($record->name, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), $actorId));
                $result['done'][] = $record->name;
            } catch (ValidationException $refused) {
                $result['left'][$this->label($record->name)] = (string) collect($refused->errors())->flatten()->first();
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $names
     *
     * @return Switched
     */
    public function off(array $names, string $actorId, bool $withAll = false): array
    {
        $records = PluginRecord::query()->whereIn('name', $names)->where('state', PluginRecord::ENABLED)->orderBy('name')->get()->all();
        $result = ['done' => [], 'left' => []];

        foreach (array_reverse($this->dependencies->ordered($records)) as $record) {
            try {
                app(DisablePlugin::class)->execute(new DisablePluginInput($record->name, $actorId, $withAll));
                $result['done'][] = $record->name;
            } catch (ValidationException $refused) {
                $result['left'][$this->label($record->name)] = (string) collect($refused->errors())->flatten()->first();
            }
        }

        return $result;
    }

    /**
     * @return Switched
     */
    public function allOff(string $actorId): array
    {
        return $this->off(array_values(PluginRecord::query()->where('state', PluginRecord::ENABLED)->pluck('name')->all()), $actorId, withAll: true);
    }

    /**
     * On again: those turned off by allOff, and not since.
     *
     * @return Switched
     */
    public function allBack(string $actorId): array
    {
        return $this->on(array_values(PluginRecord::query()->where('disabled_reason', PluginRecord::WITH_ALL)->pluck('name')->all()), $actorId);
    }

    private function label(string $name): string
    {
        return $this->registry->find($name)?->manifest?->label() ?? $name;
    }
}
