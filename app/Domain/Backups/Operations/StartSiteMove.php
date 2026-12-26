<?php

/**
 * Claims the operator's selected backup and queues the move once. Only a
 * browser with the setup token for this move can start it.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations;

use App\Domain\Backups\Jobs\BringSiteJob;
use App\Domain\Backups\Operations\Input\StartSiteMoveInput;
use App\Domain\Backups\SiteMoves;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Queries\FirstRun;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;
use Throwable;

final class StartSiteMove extends BaseOperation
{
    public function __construct(private readonly FirstRun $firstRun, private readonly SiteMoves $moves) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var StartSiteMoveInput $input */
        $id = $this->moves->authorizedId($input->token);

        if ($id === null || ($this->moves->read($id)['state'] ?? null) === 'done'
            || (! $this->moves->isRetry($id) && ! ($this->moves->isPromotion($id) ? SiteCopy::active() : $this->firstRun->needed()))) {
            throw new AuthorizationException('This browser cannot start the site move.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        /** @var StartSiteMoveInput $input */
        $id = $this->moves->authorizedId($input->token) ?? throw new AuthorizationException('The move expired.');

        $this->moves->queue($id, $input->backup, $input->asCopy);

        return $id;
    }

    protected function afterCommit(mixed $result): void
    {
        try {
            BringSiteJob::dispatch($result);
        } catch (Throwable $error) {
            report($error);
            // A site an earlier try left half restored still is (issue 1572).
            $this->moves->finish($result, false, __('Teme couldn’t start the move. Try again.'), $this->moves->read($result)['unfinished'] ?? null);
        }
    }
}
