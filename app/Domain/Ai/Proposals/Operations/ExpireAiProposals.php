<?php

/**
 * Settles the proposals nobody decided on within seven days as expired and
 * drops their text. The operator's daily run alone.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Operations;

use App\Domain\Ai\Proposals\Operations\Input\ExpireAiProposalsInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Teme\Contracts\Operations\OperationInput;

final class ExpireAiProposals extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        // The operator's daily run alone (docs/architecture/operations.md, The operator).
        if ($input->actorId() === null && Operator::isPresent()) {
            return;
        }

        throw new AuthorizationException('Only the operator expires AI proposals.');
    }

    protected function validate(OperationInput $input): void
    {
        /** @var ExpireAiProposalsInput $input */
        Validator::make(['limit' => $input->limit], ['limit' => ['required', 'integer', 'min:1', 'max:10000']])->validate();
    }

    /**
     * Returns how many were settled.
     */
    protected function perform(OperationInput $input): int
    {
        /** @var ExpireAiProposalsInput $input */
        // One chunk; a row another transaction holds is left for the next run.
        return DB::update(<<<'SQL'
            UPDATE ai_proposals SET state = 'expired', changes = NULL, settled_at = ?::timestamptz
            WHERE id IN (
                SELECT id FROM ai_proposals
                WHERE state = 'waiting' AND expires_at <= ?::timestamptz
                ORDER BY expires_at
                LIMIT ?
                FOR UPDATE SKIP LOCKED
            )
            SQL, [$input->now->format('Y-m-d H:i:s.uP'), $input->now->format('Y-m-d H:i:s.uP'), $input->limit]);
    }
}
