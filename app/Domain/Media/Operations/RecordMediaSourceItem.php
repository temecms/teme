<?php

/**
 * Keeps which library file an item of a plugin's media source became (issue
 * 1291). Only someone who may change the file may, as the person who brought
 * it in is.
 *
 * @package Teme
 * @since   2.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\RecordMediaSourceItemInput;
use App\Domain\Support\Operations\BaseOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Teme\Contracts\Operations\OperationInput;

final class RecordMediaSourceItem extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var RecordMediaSourceItemInput $input */
        $user = User::find($input->actorId());

        if ($user === null || ! Gate::forUser($user)->allows('update', Media::query()->findOrFail($input->mediaId))) {
            throw new AuthorizationException('Not permitted to change this file.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RecordMediaSourceItemInput $input */
        Validator::make(
            ['plugin' => $input->plugin, 'source' => $input->source, 'item' => $input->itemId],
            ['plugin' => ['required', 'string', 'max:64'], 'source' => ['required', 'string', 'max:40'], 'item' => ['required', 'string', 'max:500']],
        )->validate();
    }

    protected function perform(OperationInput $input): null
    {
        /** @var RecordMediaSourceItemInput $input */
        // Brought in again after its first file went to the trash: the newest file is the one to offer.
        DB::table('media_source_items')->upsert(
            [['plugin' => $input->plugin, 'source' => $input->source, 'item_id' => $input->itemId, 'media_id' => $input->mediaId, 'created_at' => now()]],
            ['plugin', 'source', 'item_id'],
            ['media_id', 'created_at'],
        );

        return null;
    }
}
