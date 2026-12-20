<?php

/**
 * Opens a move to replace this copy when a backup administrator proves their
 * password. The new move is always for the real site.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations;

use App\Domain\Backups\Operations\Input\OpenSitePromotionInput;
use App\Domain\Backups\SiteMoves;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class OpenSitePromotion extends BaseOperation
{
    public function __construct(private readonly SiteMoves $moves) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var OpenSitePromotionInput $input */
        $actor = User::query()->find($input->actor);

        if (! SiteCopy::active() || $actor === null || ! $actor->can('backups.manage')) {
            throw new AuthorizationException('You cannot make this the real site.');
        }

        if (! Hash::check($input->password, $actor->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => __('That password isn’t right.')]);
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): string
    {
        return $this->moves->open(promotion: true);
    }
}
