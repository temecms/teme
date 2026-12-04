<?php

/**
 * Attaches a WordPress export file already on this server to Tools › Import:
 * copies it onto the private disk, peeks that it is an export, marks it
 * reading, and after commit queues the same reading job as a browser upload.
 * Needs the operator’s shell. Paths must sit under `teme.import.file_paths`.
 *
 * @package Teme
 * @since   next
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

        $written = Storage::disk('local')->put($file->path(), $ready['bytes']);

        if ($written !== true) {
            $file->delete();

            throw ValidationException::withMessages([
                'path' => 'Teme couldn’t keep a copy of that export file. Try again.',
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
     * The export’s real path, size, sha256 and bytes, or a refusal naming what is wrong.
     *
     * @return array{path: string, size: int, sha256: string, bytes: string}
     *
     * @throws ValidationException
     */
    private function readyPath(string $path): array
    {
        $real = realpath($path);

        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            throw ValidationException::withMessages([
                'path' => 'Name a WordPress export .xml file that this server can read.',
            ]);
        }

        if (! str_ends_with(strtolower($real), '.xml')) {
            throw ValidationException::withMessages([
                'path' => 'Choose the .xml file from WordPress’s Tools › Export.',
            ]);
        }

        if (UploadsCopy::reachesApplication($real)) {
            throw ValidationException::withMessages([
                'path' => 'That path is among the application’s own files. Keep the export under a folder listed in TEME_IMPORT_FILE_PATHS.',
            ]);
        }

        if (! $this->underAllowed($real)) {
            throw ValidationException::withMessages([
                'path' => 'That path is outside the folders TEME_IMPORT_FILE_PATHS allows.',
            ]);
        }

        $bytes = file_get_contents($real);

        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages([
                'path' => ExportPeek::REFUSED,
            ]);
        }

        $size = strlen($bytes);
        $limitMb = max(1, (int) config('teme.import.max_file_mb'));
        $limitBytes = $limitMb * 1024 * 1024;

        if ($size > $limitBytes) {
            $gigabytes = max(1, intdiv($limitMb, 1024));

            throw ValidationException::withMessages([
                'path' => "This file is larger than {$gigabytes} GB. Export a part of the site at a time: WordPress’s Tools › Export can export one type, or a range of dates.",
            ]);
        }

        $why = ExportPeek::refuse(substr($bytes, 0, ExportPeek::BYTES));

        if ($why !== null) {
            throw ValidationException::withMessages([
                'path' => $why,
            ]);
        }

        $sha256 = hash('sha256', $bytes);

        $existing = ImportFile::query()
            ->where('sha256', $sha256)
            ->whereNull('deleted_at')
            ->whereIn('state', ['reading', 'ready'])
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'path' => 'That export is already attached to an import.',
            ]);
        }

        return [
            'path' => $real,
            'size' => $size,
            'sha256' => $sha256,
            'bytes' => $bytes,
        ];
    }

    /**
     * Whether the real path sits under one of the folders TEME_IMPORT_FILE_PATHS names.
     */
    private function underAllowed(string $real): bool
    {
        /** @var list<string> $roots */
        $roots = config('teme.import.file_paths', []);
        $file = rtrim(str_replace('\\', '/', $real), '/');

        foreach ($roots as $root) {
            $root = trim((string) $root);

            if ($root === '') {
                continue;
            }

            $resolved = realpath($root);

            if ($resolved === false || ! is_dir($resolved)) {
                continue;
            }

            $prefix = rtrim(str_replace('\\', '/', $resolved), '/').'/';

            if (str_starts_with($file, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
