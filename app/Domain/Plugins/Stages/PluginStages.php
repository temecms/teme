<?php

/**
 * The editorial stages enabled plugins declare, and those they make while they
 * run (issue 2041). Of the declared, what is offered is the snapshot recorded
 * with the plugin's consent, never a manifest nobody checked.
 * A stage whose plugin is off or gone is still read, from the record the plugin
 * left or from its own key, so an item never loses its stage (issue 972).
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Stages;

use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLabel;
use App\Domain\Plugins\PluginRecords;
use App\Models\User;

final readonly class PluginStages
{
    public function __construct(private PluginRecords $records) {}

    /**
     * The stages of every enabled plugin: plugin name order, then each plugin's
     * own `order`.
     *
     * @return list<DeclaredStage>
     */
    public function offered(): array
    {
        $stages = [];
        $locale = app()->getLocale();

        foreach ($this->records->enabled() as $record) {
            $words = ManifestText::for($record->code);

            foreach (self::ofRecord($record) as $entry) {
                $stages[] = $this->stage($record, $entry, $words->text($entry['label'], $locale), true);
            }
        }

        return $stages;
    }

    /**
     * The enabled plugin's stage kept under this value, or null.
     */
    public function offeredAs(string $value): ?DeclaredStage
    {
        foreach ($this->offered() as $stage) {
            if ($stage->value === $value) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * The stage an imported item with this WordPress status gets, as
     * `{code}:{key}`, from the enabled plugins' `imports.statuses`; null when
     * none of them maps it. The plugins are read in name order, the first wins.
     */
    public function importedStage(string $wordpressStatus): ?string
    {
        foreach ($this->importMaps() as $status => $value) {
            if ($status === $wordpressStatus) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Every enabled plugin's `imports.statuses`, a WordPress status to the stored
     * stage, for stages the plugin still declares.
     *
     * @return array<string, string>
     */
    public function importMaps(): array
    {
        $maps = [];

        foreach ($this->records->enabled() as $record) {
            $keys = array_column(self::declaredBy($record), 'key');
            $declared = $record->consent['importStatuses'] ?? [];

            foreach (is_array($declared) ? $declared : [] as $status => $key) {
                if (is_string($key) && in_array($key, $keys, true) && ! isset($maps[(string) $status])) {
                    $maps[(string) $status] = $record->code.':'.$key;
                }
            }
        }

        return $maps;
    }

    /**
     * Each stored value read: the stage as its plugin declares it while the
     * plugin is on; while it is off or gone, its recorded label, else its key
     * spelled out, with the plugin marked off.
     *
     * @param  list<string>  $values
     *
     * @return array<string, DeclaredStage> by stored value
     */
    public function describe(array $values): array
    {
        $offered = [];

        foreach ($this->offered() as $stage) {
            $offered[$stage->value] = $stage;
        }

        $read = [];

        foreach (array_unique($values) as $value) {
            if (isset($offered[$value])) {
                $read[$value] = $offered[$value];

                continue;
            }

            [$code, $key] = array_pad(explode(':', $value, 2), 2, '');
            $record = PluginRecord::query()->where('code', $code)->first();
            $entry = $record === null ? null : array_find(self::ofRecord($record), fn (array $one): bool => $one['key'] === $key);
            $label = is_array($entry) ? (string) $entry['label'] : ucfirst(str_replace('-', ' ', $key));
            $read[$value] = new DeclaredStage($value, $code, $key, $label, 'neutral', 0, null, $record === null ? $code : PluginLabel::of($record->name, $record->code, app()->getLocale()), false);
        }

        return $read;
    }

    /**
     * Whether this person may move a draft into the stage: whoever holds the
     * permission it names, or anyone when it names none. Whether they may edit
     * the draft is the operation's own check.
     */
    public function permits(User $user, DeclaredStage $stage): bool
    {
        return $stage->permission === null || $user->can($stage->permission);
    }

    /**
     * @param  array{key: string, label: string, tone?: string, order?: int, permission?: string|null}  $entry
     */
    private function stage(PluginRecord $record, array $entry, string $label, bool $on): DeclaredStage
    {
        return new DeclaredStage(
            value: $record->code.':'.$entry['key'],
            code: $record->code,
            key: $entry['key'],
            label: $label,
            tone: $entry['tone'] ?? 'neutral',
            order: (int) ($entry['order'] ?? 0),
            permission: isset($entry['permission']) ? PluginPermissions::name($record->code, $entry['permission']) : null,
            plugin: PluginLabel::of($record->name, $record->code, app()->getLocale()),
            on: $on,
        );
    }

    /**
     * A plugin's stages, those its manifest declares and those it made while
     * it ran (issue 2041), in their order; a declared one wins its key.
     *
     * @return list<array{key: string, label: string, tone?: string, order?: int, permission?: string|null}>
     */
    public static function ofRecord(PluginRecord $record): array
    {
        $declared = self::declaredBy($record);
        $keys = array_column($declared, 'key');
        $stages = [...$declared, ...array_filter(MadeStages::of($record), fn (array $made): bool => ! in_array($made['key'], $keys, true))];
        usort($stages, fn (array $a, array $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        return $stages;
    }

    /**
     * The checked stages a record holds; none for a plugin that declares none.
     *
     * @return list<array{key: string, label: string, tone?: string, order?: int, permission?: string|null}>
     */
    public static function declaredBy(PluginRecord $record): array
    {
        $entries = $record->consent['stages'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, is_array(...))) : [];
    }
}
