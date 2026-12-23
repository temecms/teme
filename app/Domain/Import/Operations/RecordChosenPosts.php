<?php

/**
 * Keeps what an import of chosen categories brings and leaves, by the old
 * site's own numbers (issue 1325). Only an import's actor may call it.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Input\RecordChosenPostsInput;
use App\Domain\Import\Queries\ChosenPosts;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class RecordChosenPosts extends BaseOperation
{
    use AuthorizesImports;

    /** Rows one statement writes. */
    private const int CHUNK = 1000;

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var RecordChosenPostsInput $input */
        if (! ImportRun::query()->whereKey($input->runId)->where('source_id', $input->sourceId)->exists()) {
            throw ValidationException::withMessages(['run' => 'That run isn’t one of this source’s.']);
        }

        if (array_diff(array_keys($input->ids), ChosenPosts::KINDS) !== []) {
            throw ValidationException::withMessages(['ids' => 'That isn’t a kind an import of chosen categories keeps.']);
        }
    }

    protected function perform(OperationInput $input): null
    {
        /** @var RecordChosenPostsInput $input */
        if ($input->fresh) {
            DB::table('import_chosen')->where('source_id', $input->sourceId)->delete();
        }

        foreach ($input->ids as $kind => $ids) {
            foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK) as $chunk) {
                DB::table('import_chosen')->insertOrIgnore(array_map(fn (int $id): array => ['source_id' => $input->sourceId, 'kind' => $kind, 'object_id' => $id], $chunk));
            }
        }

        return null;
    }
}
