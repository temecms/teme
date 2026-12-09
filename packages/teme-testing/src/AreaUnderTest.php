<?php

/**
 * A plugin's own admin area in a test: its rows, figures, stored values,
 * saves and actions asked through the same context builders and Operations
 * the admin uses, so the plugin is told what it is told on a real page and
 * meets the same checks, answers cleaned and budgets included.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Operations\ActOnPluginRecords;
use App\Domain\Plugins\Operations\Input\ActOnPluginRecordsInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use Closure;
use PHPUnit\Framework\Assert;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\TableQuery;

final class AreaUnderTest
{
    /**
     * @param  Closure(?Person): Person  $person  who a step acts as when none is named
     *
     * @since 1.22.0
     */
    public function __construct(
        private readonly string $name,
        private readonly string $code,
        private readonly Acting $acting,
        private readonly Closure $person,
    ) {}

    /**
     * One page of a declared table's rows as the admin reads them: each its
     * id, cleaned cells and the actions not offered on it. Fails the test
     * with the line the table would show when the plugin couldn't answer.
     *
     * @return array{rows: list<array{id: string, cells: array<string, array{kind: string, value: string|int|float, tone?: string}>, unavailable: list<string>, queued: list<string>}>, total: int|null, failed: string|null}
     *
     * @since 1.22.0
     */
    public function rows(string $record, string $search = '', int $page = 1, ?Person $as = null): array
    {
        $plugin = $this->plugin();
        $tables = $plugin->area->tables($record);

        if ($tables === []) {
            Assert::fail("{$this->name}'s area declares no table of \"{$record}\".");
        }

        $perPage = is_int($tables[0]['perPage'] ?? null) ? min(100, max(1, $tables[0]['perPage'])) : 20;
        $read = app(AreaReads::class)->rows($plugin, $tables[0], new TableQuery($page, $perPage, $search, [], null, 'asc'), $this->context($as));

        if ($read['failed'] !== null) {
            Assert::fail("{$this->name}'s rows of {$record} couldn't be shown: {$read['failed']}");
        }

        return $read;
    }

    /**
     * A figures block's items as the admin reads them, by figure id.
     *
     * @return array<string, array{id: string, label: string, format: string, value: string|int|float|null, change: float|null}>
     *
     * @since 1.22.0
     */
    public function figures(string $page, string $block, ?Person $as = null): array
    {
        $plugin = $this->plugin();
        $declared = $plugin->area->block($page, $block);

        if ($declared === null || ($declared['type'] ?? null) !== 'figures') {
            Assert::fail("{$this->name}'s area declares no figures block \"{$block}\" on \"{$page}\".");
        }

        $read = app(AreaReads::class)->figures($plugin, $page, $declared, $this->context($as));

        if ($read['failed'] !== null) {
            Assert::fail("{$this->name}'s figures {$page}/{$block} couldn't be shown: {$read['failed']}");
        }

        $byId = [];

        foreach ($read['items'] as $item) {
            $byId[$item['id']] = $item;
        }

        return $byId;
    }

    /**
     * The values a record stores, as the edit form asks for them; null when
     * the plugin has no such record.
     *
     * @return array<string, mixed>|null
     *
     * @since 1.22.0
     */
    public function values(string $record, string $id, ?Person $as = null): ?array
    {
        $plugin = $this->plugin();
        $failed = null;
        $values = app(AreaReads::class)->values($plugin, $record, $id, $plugin->area->fields($record), $this->context($as), $failed);

        if ($failed !== null) {
            Assert::fail("{$this->name}'s values of {$record} couldn't be read: {$failed}");
        }

        return $values;
    }

    /**
     * Saves a record through SavePluginRecord as this person, a new one when
     * the id is null. Fails the test with the refusal.
     *
     * @param  array<array-key, mixed>  $values
     *
     * @return array{id: string, changed: bool, generated: array<string, string>}
     *
     * @since 1.22.0
     */
    public function save(string $record, ?string $id, array $values, ?Person $as = null): array
    {
        $as = ($this->person)($as);

        /** @var array{id: string, changed: bool, generated: array<string, string>} */
        return $this->acting->as($as, fn (): mixed => app(SavePluginRecord::class)->execute(new SavePluginRecordInput($this->code, $record, $id, $values, (string) $as->id)), "Saving {$record} in {$this->name}");
    }

    /**
     * Runs a built-in action (delete, enable and the like) on these records
     * through ActOnPluginRecords as this person, confirming it as the admin
     * asks them to. Fails the test with the refusal.
     *
     * @param  list<string>  $ids
     *
     * @return array{count: int, changed: bool}
     *
     * @since 1.22.0
     */
    public function act(string $record, string $action, array $ids, ?Person $as = null, bool $confirmed = true): array
    {
        $as = ($this->person)($as);

        /** @var array{count: int, changed: bool} */
        return $this->acting->as($as, fn (): mixed => app(ActOnPluginRecords::class)->execute(new ActOnPluginRecordsInput($this->code, $record, $action, $ids, $confirmed, (string) $as->id)), "Running {$action} on {$record} in {$this->name}");
    }

    /**
     * The context the plugin is told, built as core builds it for this person.
     */
    private function context(?Person $as): AreaContext
    {
        return AreaContexts::for($this->code, (string) ($this->person)($as)->id);
    }

    private function plugin(): AreaPlugin
    {
        return app(PluginAreas::class)->find($this->code) ?? Assert::fail("{$this->name} has no area while it runs: enable it, and declare one.");
    }
}
