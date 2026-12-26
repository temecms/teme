<?php

/**
 * Closes the notice of a failed plugin or theme request, for everyone (issue 1751): a person who holds
 * extensions.install, or the operator. The request stays as it is; it changes no code, so it asks for no
 * password.
 *
 * @package Teme
 * @since   4.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\Operations\Concerns\AuthorizesExtensionChanges;
use App\Domain\Extensions\Operations\Input\DismissFailedRequestInput;
use App\Domain\Extensions\RequestStatus;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class DismissFailedRequest extends BaseOperation
{
    use AuthorizesExtensionChanges;

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): null
    {
        /** @var DismissFailedRequestInput $input */
        DB::table('extension_requests')
            ->where('id', $input->requestId)
            ->where('status', RequestStatus::Failed->value)
            ->whereNull('dismissed_at')
            ->update(['dismissed_at' => CarbonImmutable::now()]);

        return null;
    }
}
