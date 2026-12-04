<?php

/**
 * Removes a security plugin's rule set, for an enabled plugin granted
 * requests.gate (issue 357), so it refuses nobody. Logged in the security
 * log when there was one; the gates file is compiled again after commit.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Operations;

use App\Domain\Security\Gates\GateCompiler;
use App\Domain\Security\Gates\GateGrant;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Security\Operations\Input\WithdrawGateRulesInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;

final class WithdrawGateRules extends BaseOperation
{
    public function __construct(private readonly SecurityLog $log) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var WithdrawGateRulesInput $input */
        GateGrant::require($input->plugin);
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    /**
     * Whether there was a rule set to remove.
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var WithdrawGateRulesInput $input */
        $record = GateGrant::require($input->plugin);
        $removed = GateRuleRecord::query()->whereKey($record->id)->lockForUpdate()->delete() > 0;

        if ($removed) {
            $this->log->record(SecurityEventType::GateRulesWithdrawn, $input->actorId(), null, ['plugin' => $input->plugin]);
        }

        return $removed;
    }

    protected function afterCommit(mixed $result): void
    {
        app(GateCompiler::class)->compileQuietly();
    }
}
