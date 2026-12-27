<?php

/**
 * Asks the installer to look for newer versions of the installed plugins and
 * themes at its next pass, not at its hourly look (issue 1373). Someone who may
 * install, or the operator. Changes no plugin.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\Operations\Concerns\AuthorizesExtensionChanges;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class AskForUpdateCheck extends BaseOperation
{
    use AuthorizesExtensionChanges;

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): null
    {
        DB::table('extension_update_checks')->upsert([['id' => 1, 'asked_at' => CarbonImmutable::now()]], ['id'], ['asked_at']);

        return null;
    }
}
