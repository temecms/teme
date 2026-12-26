<?php

/**
 * Removes an export file’s bytes and its read rows, and marks the file
 * deleted. Needs `imports.run`.
 *
 * @package Teme
 * @since   1.4.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Input\DeleteImportFileInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class DeleteImportFile extends BaseOperation
{
    use AuthorizesImports;

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var DeleteImportFileInput $input */
        Validator::make(
            ['file' => $input->fileId],
            ['file' => ['required', 'string', Rule::exists('import_files', 'id')->whereNull('deleted_at')]],
        )->validate();
    }

    protected function perform(OperationInput $input): mixed
    {
        /** @var DeleteImportFileInput $input */
        $file = ImportFile::query()->whereKey($input->fileId)->lockForUpdate()->firstOrFail();

        if ($file->deleted_at !== null) {
            throw ValidationException::withMessages([
                'file' => 'That export file is already gone.',
            ]);
        }

        // A run reads the file to its end, the pictures after the articles too: an empty list would look like the end (issue 1474).
        if (ImportRun::query()->where('file_id', $file->id)->where('state', ImportRunState::Running->value)->exists()) {
            throw ValidationException::withMessages([
                'file' => 'An import from this file is running, so the file stays until that import ends.',
            ]);
        }

        $path = $file->path();
        DB::table('import_file_rows')->where('file_id', $file->id)->delete();
        Storage::disk('local')->delete($path);
        $file->forceFill(['deleted_at' => now()])->save();

        return null;
    }
}
