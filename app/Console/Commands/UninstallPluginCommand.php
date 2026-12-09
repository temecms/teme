<?php

/**
 * Uninstalls a plugin from Teme's records at the server's shell: lists
 * everything it brought, refuses while anything depends on it, then
 * removes all of it in one step.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Plugins\Operations\UninstallPlugin;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Uninstall\PluginInventory;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Brought from PluginInventory
 */
final class UninstallPluginCommand extends Command
{
    /** @var string */
    protected $signature = 'teme:plugins:uninstall {name : The plugin’s Composer name} {--dry-run : List what it would remove and what stops it, and change nothing} {--force : Uninstall without asking}';

    /** @var string */
    protected $description = 'Remove a disabled plugin and everything it brought: tables, settings, scripts, gate rules, log notes and its record';

    public function handle(PluginRegistry $registry, PluginInventory $inventory, UninstallPlugin $uninstall): int
    {
        $name = (string) $this->argument('name');
        $record = PluginRecord::query()->where('name', $name)->first();
        $label = $registry->find($name)?->manifest?->label() ?? $name;

        if ($record === null) {
            $this->components->error(__('No plugin is named ":name".', ['name' => $name]));

            return self::FAILURE;
        }

        $this->line(__(':label brought:', ['label' => $label]));

        foreach ($this->lines($inventory->of($record)) as $line) {
            $this->line('  '.$line);
        }

        $this->line('  '.__('Its consent and its record.'));

        $blockers = $inventory->blockers($record);

        if ($blockers !== []) {
            $this->components->error(__('It can’t be uninstalled while:'));

            foreach ($blockers as $blocker) {
                $this->line('  '.$blocker);
            }

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->components->info(__('Dry run: nothing was removed.'));

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm(__('Remove all of this, for good?'))) {
            $this->components->info(__('Nothing was removed.'));

            return self::SUCCESS;
        }

        $this->laravel->instance(Elevation::class, new OperatorElevation);

        try {
            $uninstall->execute(new UninstallPluginInput($name));
        } catch (ValidationException $refused) {
            $this->components->error((string) collect($refused->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->components->info(__(':label is uninstalled. Its package is Composer’s to remove.', ['label' => $label]));

        return self::SUCCESS;
    }

    /**
     * What the plugin brought, each as one line; nothing a plugin didn't bring.
     *
     * @param  Brought  $brought
     *
     * @return list<string>
     */
    private function lines(array $brought): array
    {
        $lines = [];

        foreach ($brought['tables'] as $table) {
            $rows = $this->approximateRows($table);
            $lines[] = $rows === null ? $table : __(':table (about :count rows)', ['table' => $table, 'count' => $rows]);
        }

        if ($brought['settings']) {
            $lines[] = __('Its saved settings and :count secrets.', ['count' => $brought['secrets']]);
        }

        if ($brought['scripts'] > 0) {
            $lines[] = __(':count script approvals.', ['count' => $brought['scripts']]);
        }

        if ($brought['websites'] > 0) {
            $lines[] = __(':count allowed websites.', ['count' => $brought['websites']]);
        }

        if ($brought['values'] > 0) {
            $lines[] = __('Its own values on :count items, in every version.', ['count' => $brought['values']]);
        }

        if ($brought['gateRules']) {
            $lines[] = __('Its request gate rules.');
        }

        if ($brought['securityNotes'] > 0) {
            $lines[] = __(':count security log notes.', ['count' => $brought['securityNotes']]);
        }

        $kept = array_merge($brought['types'], $brought['taxonomies'], $brought['fields']);

        if ($kept !== []) {
            $lines[] = __('It also owns :names, which stay as the site’s own.', ['names' => implode(', ', $kept)]);
        }

        return $lines;
    }

    private function approximateRows(string $table): ?int
    {
        $estimate = DB::table('pg_class')->where('relname', $table)->value('reltuples');

        if (! is_numeric($estimate) || (float) $estimate < 0) {
            return null;
        }

        return (int) round((float) $estimate);
    }
}
