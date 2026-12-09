<?php

/**
 * Uninstalls a plugin from Teme's records: only the operator at the server's
 * shell, after confirming. Refused, writing nothing, while its cards are
 * placed in content, items or field values of its types exist (the trash
 * included), or an enabled plugin requires it. Otherwise removes in one
 * step everything it brought: its tables, saved settings and secrets,
 * scripts and allowed websites, permissions, its own values on items, its
 * gate rules, its security log notes, its consent and its record. The
 * content types, taxonomies and fields it owned stay as the site's own.
 * Its package is Composer's to remove. Returns what was removed.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Plugins\Downloads\DownloadFolders;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\RemovesPluginRows;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Plugins\Uninstall\PluginInventory;
use App\Domain\Security\Gates\GateCompiler;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Domain\Types\TypeOwners;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * @phpstan-import-type Brought from PluginInventory
 */
final class UninstallPlugin extends BaseOperation implements RequiresElevation
{
    use RemovesPluginRows;

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly PluginRecords $records,
        private readonly PluginMigrations $migrations,
        private readonly SecurityLog $log,
        private readonly PluginInventory $inventory,
    ) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException;
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var UninstallPluginInput $input */
        $this->checked($input->name);
    }

    /**
     * @return Brought
     */
    protected function perform(OperationInput $input): array
    {
        /** @var UninstallPluginInput $input */
        $record = PluginRecord::query()->where('name', $input->name)->lockForUpdate()->first();
        $this->checked($input->name, $record);
        $record ??= throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);

        // Counted before anything goes, so the line in the log says what was removed.
        $brought = $this->inventory->of($record);
        $code = $record->code;

        $this->removeRows($record, true);
        $notes = PluginInventory::forgetNotes($code);

        // The types it brought stay, as the site's own, with no items (checked above).
        $released = TypeOwners::release($record->name, ['types' => [], 'taxonomies' => [], 'fields' => []]);

        // Its gate rules go with its row (cascade); the compiled file follows after commit.
        $record->delete();

        $this->log->record(SecurityEventType::PluginUninstalled, null, context: [
            'plugin' => $record->name,
            'code' => $code,
            'tables' => $brought['tables'],
            'settings_removed' => $brought['settings'],
            'secrets_removed' => $brought['secrets'],
            'scripts_removed' => $brought['scripts'],
            'websites_removed' => $brought['websites'],
            'items_cleared' => $brought['values'],
            'gate_rules_removed' => $brought['gateRules'],
            'security_notes_removed' => $notes,
            'types_kept' => $released['types'],
        ]);
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$code, ['plugin:'.$code]));

        DB::afterCommit(fn () => $this->records->changed());
        DB::afterCommit(fn () => DownloadFolders::remove($code));
        DB::afterCommit(TypeOwners::changed(...));

        if ($brought['gateRules']) {
            DB::afterCommit(fn () => app(GateCompiler::class)->compileQuietly());
        }

        return $brought;
    }

    /**
     * Refuses a plugin that has no row, that is still enabled while its
     * code is installed, or that something depends on, naming each.
     */
    private function checked(string $name, ?PluginRecord $locked = null): void
    {
        $record = $locked ?? PluginRecord::query()->where('name', $name)->first();

        if ($record === null) {
            throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$name}\"."]]);
        }

        $found = $this->registry->find($name);

        if ($record->state === PluginRecord::ENABLED && $found !== null && $found->manifest !== null) {
            throw ValidationException::withMessages(['plugin' => ['Disable it before you uninstall it.']]);
        }

        $blockers = $this->inventory->blockers($record);

        if ($blockers !== []) {
            throw ValidationException::withMessages(['plugin' => $blockers]);
        }
    }
}
