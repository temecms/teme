<?php

/**
 * The enabled plugins that take over blocks and shortcodes kept from an old
 * WordPress site, and their conversion of one: within 250 ms, reading only,
 * the values checked against the card's own fields. A plugin that throws,
 * runs over or gives values its card refuses is recorded as faulted and the
 * block stays as it was.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks;

use App\Domain\Cards\Plugin\PluginCards;
use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\SettingRules;
use App\Domain\Site\Insertions\ContributorTooSlow;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use LogicException;
use Teme\Contracts\Import\ConvertsImportedBlocks;
use Teme\Contracts\Import\ImportedBlock;
use Teme\Contracts\Settings\SettingsGroup;
use Throwable;

final readonly class ImportedConverters
{
    /** The longest one conversion may take, in milliseconds. */
    public const int CALL_BUDGET_MS = 250;

    public function __construct(
        private Container $container,
        private LoadedPlugins $loaded,
        private PluginRecords $records,
        private PluginRegistry $registry,
        private PluginCards $cards,
        private ColumnClock $clock,
    ) {}

    /**
     * Every block and shortcode a running plugin takes over whose card the
     * plugin offers, in plugin code order, then as each manifest declares
     * them.
     *
     * @return list<ImportedConverter>
     */
    public function all(): array
    {
        $running = array_filter($this->loaded->running(), fn (object $plugin): bool => $plugin instanceof ConvertsImportedBlocks);
        $found = [];

        foreach ($this->records->enabled() as $record) {
            $handler = $running[$record->name] ?? null;
            $manifest = $this->registry->all()[$record->name]->manifest ?? null;

            if (! $handler instanceof ConvertsImportedBlocks || $manifest === null) {
                continue;
            }

            foreach (DeclaredImportedBlocks::of($manifest) as $declared) {
                $card = $this->cards->find("{$record->code}:{$declared['card']}");

                if ($card !== null) {
                    $found[(string) $record->code][] = new ImportedConverter((string) $record->name, (string) $record->code, $manifest->label(), $declared['kind'], $declared['name'], $card, $handler);
                }
            }
        }

        ksort($found, SORT_STRING);

        return array_merge([], ...array_values($found));
    }

    /**
     * The converter for this kind and name: the plugin's with this code
     * when one is named, otherwise the first by plugin code; null when none
     * takes it over.
     */
    public function find(string $kind, string $name, ?string $code = null): ?ImportedConverter
    {
        foreach ($this->all() as $converter) {
            if ($converter->kind === $kind && $converter->name === $name && ($code === null || $converter->code === $code)) {
                return $converter;
            }
        }

        return null;
    }

    /**
     * The values of the converter's card for this block, checked against the
     * card's fields; null when the plugin can't convert it, throws, runs
     * over its budget, or gives values the card refuses.
     *
     * @return array<string, mixed>|null
     */
    public function convert(ImportedConverter $converter, ImportedBlock $block): ?array
    {
        $started = $this->clock->nanoseconds();

        try {
            $values = $converter->handler->convert($block);
        } catch (Throwable $failure) {
            $this->fault($converter, $failure);

            return null;
        }

        $took = intdiv($this->clock->nanoseconds() - $started, 1_000_000);

        if ($took > self::CALL_BUDGET_MS) {
            $this->fault($converter, new ContributorTooSlow($converter->owner, $took, self::CALL_BUDGET_MS, 'imported block conversion'));

            return null;
        }

        if (! is_array($values)) {
            return null;
        }

        $group = new SettingsGroup(
            key: 'card.'.$converter->code,
            label: $converter->card->label,
            description: $converter->card->description,
            section: 'plugins',
            ability: 'content.update',
            settings: $converter->card->fields,
            since: 'next',
        );

        try {
            SettingRules::validateValues($group, $values);
        } catch (ValidationException $refused) {
            $this->fault($converter, new LogicException("{$converter->owner} gave values its card refuses: ".implode(' ', array_merge(...array_values($refused->errors())))));

            return null;
        }

        return $values;
    }

    /**
     * The converters as the editor is told them.
     *
     * @return list<array{kind: string, name: string, plugin: string, pluginLabel: string, card: string}>
     */
    public function forBrowser(): array
    {
        return array_map(fn (ImportedConverter $converter): array => $converter->forBrowser(), $this->all());
    }

    private function fault(ImportedConverter $converter, Throwable $failure): void
    {
        $this->container->make(ListenerFaults::class)->record($converter->owner, $converter->owner.'#imported-blocks', ConvertsImportedBlocks::class, $failure);
    }
}
