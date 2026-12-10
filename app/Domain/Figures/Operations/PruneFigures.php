<?php

/**
 * Deletes one chunk of cached figures for days before a moment, as the operator. The cache is the provider's numbers, disposable; days older than 400 are not kept (issue 609).
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations;

use App\Domain\Figures\Operations\Input\PruneFiguresInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class PruneFigures extends BaseOperation
{
    /** Days of figures kept. */
    public const int KEEP_DAYS = 400;

    protected function authorize(OperationInput $input): void
    {
        // The operator's daily run alone (docs/architecture/operations.md, The operator).
        if ($input->actorId() === null && Operator::isPresent()) {
            return;
        }

        throw new AuthorizationException('Only the operator prunes the figures cache.');
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    protected function perform(OperationInput $input): int
    {
        /** @var PruneFiguresInput $input */
        return DB::delete(
            'DELETE FROM item_figures WHERE id IN (SELECT id FROM item_figures WHERE day < ?::date ORDER BY day LIMIT ? FOR UPDATE SKIP LOCKED)',
            [$input->before->toDateString(), $input->limit],
        );
    }
}
