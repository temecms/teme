<?php

/**
 * Opens a backup move while the site has no account and the operator knows
 * the setup code. Returns the short-lived token for the operator's browser.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations;

use App\Domain\Backups\Operations\Input\OpenSiteMoveInput;
use App\Domain\Backups\SiteMoves;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Queries\FirstRun;
use App\Domain\Users\SetupCode;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;

final class OpenSiteMove extends BaseOperation
{
    public function __construct(
        private readonly FirstRun $firstRun,
        private readonly SetupCode $code,
        private readonly SiteMoves $moves,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var OpenSiteMoveInput $input */
        if (! $this->firstRun->needed() || ! $this->code->matches($input->code)) {
            throw new AuthorizationException('Not permitted to bring a site here.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        return $this->moves->open();
    }
}
