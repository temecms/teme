<?php

/**
 * Makes this copy the real site as it is, when a backup administrator proves
 * their password: email, the schedule and search engines start, and nothing
 * on the site changes. The backup places the copy brought back stay paused,
 * since the old site still backs up into them.
 *
 * @package Teme
 * @since   2.0.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations;

use App\Domain\Backups\Operations\Input\UseCopyAsRealSiteInput;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class UseCopyAsRealSite extends BaseOperation
{
    public function __construct(private readonly SecurityLog $log) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var UseCopyAsRealSiteInput $input */
        $actor = User::query()->find($input->actor);

        if (! SiteCopy::active() || $actor === null || ! $actor->can('backups.manage')) {
            throw new AuthorizationException('You cannot use this copy as the real site.');
        }

        if (! Hash::check($input->password, $actor->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => __('That password isn’t right.')]);
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): bool
    {
        /** @var UseCopyAsRealSiteInput $input */
        app(SettingsWriter::class)->write(new SettingsWrite(SiteCopy::GROUP, [SiteCopy::KEY => false], actorId: $input->actor));
        $this->log->record(SecurityEventType::SiteMadeReal, $input->actor);

        return true;
    }
}
