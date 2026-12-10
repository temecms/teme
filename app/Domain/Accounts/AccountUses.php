<?php

/**
 * Which enabled plugins use which provider's accounts: the plugins that
 * declare it in `contributes.accounts` and were granted accounts.use when
 * they were enabled.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use Teme\Contracts\Plugins\Capability;

final readonly class AccountUses
{
    public function __construct(private PluginRegistry $plugins) {}

    /**
     * Each plugin that uses the provider's accounts, with what it does with them.
     *
     * @return list<array{code: string, label: string, why: string}>
     */
    public function by(string $provider): array
    {
        $uses = [];

        foreach ($this->all() as $code => $use) {
            if (isset($use['provides'][$provider])) {
                $uses[] = ['code' => $code, 'label' => $use['label'], 'why' => $use['provides'][$provider]['why']];
            }
        }

        usort($uses, fn (array $one, array $other): int => strcasecmp($one['label'], $other['label']));

        return $uses;
    }

    /**
     * The providers one enabled, granted plugin declared, or none.
     *
     * @return list<string>
     */
    public function providersOf(string $code): array
    {
        return array_keys($this->all()[$code]['provides'] ?? []);
    }

    /**
     * Every enabled plugin that holds accounts.use and declares uses.
     *
     * @return array<string, array{label: string, provides: array<string, array{scopes: list<string>, why: string}>}>
     */
    private function all(): array
    {
        $granted = [];

        foreach (PluginRecord::query()->where('state', PluginRecord::ENABLED)->get(['code', 'consent']) as $record) {
            if (in_array(Capability::AccountsUse->value, $record->consent['capabilities'] ?? [], true)) {
                $granted[] = $record->code;
            }
        }

        $uses = [];

        foreach ($this->plugins->all() as $found) {
            if ($found->usable() && $found->manifest !== null && in_array($found->code, $granted, true)) {
                $declared = DeclaredAccounts::of($found->manifest);

                if ($declared !== []) {
                    $uses[$found->code] = ['label' => $found->manifest->label(), 'provides' => $declared];
                }
            }
        }

        return $uses;
    }
}
