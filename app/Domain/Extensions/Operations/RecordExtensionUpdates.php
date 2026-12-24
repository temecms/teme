<?php

/**
 * Records the newer versions the installer found (issue 1373), in place of
 * those of its last look; when it couldn't look, only that and why, and what
 * was known stays. Only the installer, as the operator.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\Operations\Input\RecordExtensionUpdatesInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class RecordExtensionUpdates extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the installer, as the operator, records the newer versions it found.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): null
    {
        /** @var RecordExtensionUpdatesInput $input */
        if ($input->updates !== null) {
            $found = array_column($input->updates, 'package');
            DB::table('extension_updates')->whereNotIn('package', $found)->delete();

            foreach ($input->updates as $update) {
                $known = DB::table('extension_updates')->where('package', $update['package'])->where('latest', $update['latest'])->exists();
                DB::table('extension_updates')->updateOrInsert(['package' => $update['package']], [...$update, ...($known ? [] : ['found_at' => $input->at])]);
            }
        }

        DB::table('extension_update_checks')->upsert([['id' => 1, 'checked_at' => $input->at, 'error' => $input->error]], ['id'], ['checked_at', 'error']);

        return null;
    }
}
