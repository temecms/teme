<?php

/**
 * Attaches a WordPress export file already on this server to Tools › Import:
 * copies it onto the private disk, peeks that it is an export, marks it
 * reading, and after commit queues the same reading job as a browser upload.
 * Needs the operator’s shell. Any folder `teme:import:uploads` accepts will
 * do, never the application’s own files, and the file is never read whole,
 * so it has no size limit (issue 901).
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\File\ExportPeek;
use App\Domain\Import\File\Jobs\ReadImportFile;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Operations\Input\AttachImportFileInput;
use App\Domain\Import\Uploads\UploadsCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class AttachImportFile extends BaseOperation
{
    /**
     * Only the operator at the server’s shell attaches a path on the server: a person in the browser never names one.
     */
    protected function authorize(OperationInput $input): void
    {
        if (! Operator::isPresent()) {
            throw new AuthorizationException('Not permitted to import a site.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var AttachImportFileInput $input */
        $this->readyPath($input->path);
    }

    /**
     * @return array{fileId: string, path: string, actorId: string|null}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var AttachImportFileInput $input */
        $ready = $this->readyPath($input->path);

        $file = ImportFile::query()->create([
            'uploaded_by' => null,
            'name' => basename($ready['path']),
            'size_bytes' => $ready['size'],
            'received_bytes' => $ready['size'],
            'sha256' => $ready['sha256'],
            'state' => 'reading',
            'refused' => null,
        ]);

        // Copied in pieces, never read whole: an export may be larger than the server's memory (issue 901).
        $stream = fopen($ready['path'], 'rb');
        $written = $stream !== false && Storage::disk('local')->writeStream($file->path(), $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        if ($written !== true) {
            $file->delete();

            throw ValidationException::withMessages([
                'path' => __('Teme couldn’t keep a copy of that export file. Try again.'),
            ]);
        }

        return [
            'fileId' => (string) $file->id,
            'path' => $ready['path'],
            'actorId' => $input->actorId(),
        ];
    }

    /**
     * After commit: the reading job runs as the operator, the same path a finished browser upload takes.
     */
    protected function afterCommit(mixed $result): void
    {
        /** @var array{fileId: string, path: string, actorId: string|null} $result */
        ReadImportFile::dispatch($result['fileId'], JobActor::of($result['actorId']));
    }

    /**
     * The export’s real path, size and sha256, read in pieces, or a refusal
     * naming what is wrong.
     *
     * @return array{path: string, size: int, sha256: string}
     *
     * @throws ValidationException
     */
    private function readyPath(string $path): array
    {
        $real = realpath($path);

        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            throw ValidationException::withMessages([
                'path' => __('Name a WordPress export .xml file that this server can read.'),
            ]);
        }

        if (! str_ends_with(strtolower($real), '.xml')) {
            throw ValidationException::withMessages([
                'path' => __('Choose the .xml file from WordPress’s Tools › Export.'),
            ]);
        }

        // The folders teme:import:uploads accepts: anywhere on the server but the application’s own files.
        if (UploadsCopy::reachesApplication($real)) {
            throw ValidationException::withMessages([
                'path' => __('That path is among the application’s own files. Keep the export in another folder on this server.'),
            ]);
        }

        $size = filesize($real);
        $handle = fopen($real, 'rb');
        $head = $handle === false ? false : fread($handle, ExportPeek::BYTES);

        if (is_resource($handle)) {
            fclose($handle);
        }

        if ($size === false || $size === 0 || $head === false || $head === '') {
            throw ValidationException::withMessages([
                'path' => ExportPeek::REFUSED,
            ]);
        }

        $why = ExportPeek::refuse($head);

        if ($why !== null) {
            throw ValidationException::withMessages([
                'path' => $why,
            ]);
        }

        $sha256 = hash_file('sha256', $real);

        if ($sha256 === false) {
            throw ValidationException::withMessages([
                'path' => __('Name a WordPress export .xml file that this server can read.'),
            ]);
        }

        $existing = ImportFile::query()
            ->where('sha256', $sha256)
            ->whereNull('deleted_at')
            ->whereIn('state', ['reading', 'ready'])
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'path' => __('That export is already attached to an import.'),
            ]);
        }

        return [
            'path' => $real,
            'size' => $size,
            'sha256' => $sha256,
        ];
    }
}
