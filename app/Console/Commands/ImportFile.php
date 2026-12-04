<?php

/**
 * teme:import:file: attaches a WordPress export .xml already on this server
 * to Tools › Import, read the same way as a browser upload. For a file too
 * large to upload through the browser, or one the host copied onto the
 * server: anywhere teme:import:uploads accepts, never the application's
 * own files, and of any size (issue 901).
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Import\Operations\AttachImportFile;
use App\Domain\Import\Operations\Input\AttachImportFileInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class ImportFile extends Command
{
    /** @var string */
    protected $signature = 'teme:import:file
        {path : A WordPress export .xml already on this server}';

    /** @var string */
    protected $description = 'Attach a WordPress export file on this server to Tools › Import';

    public function handle(AttachImportFile $attach): int
    {
        // The operator, as teme:import:uploads is (docs/architecture/operations.md).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        try {
            $result = $attach->execute(new AttachImportFileInput(
                (string) $this->argument('path'),
                null,
            ));
        } catch (ValidationException $refused) {
            $this->error((string) (collect($refused->errors())->flatten()->first() ?? __('The export couldn’t be attached.')));

            return self::FAILURE;
        }

        $this->info(__('Attached the export; reading it as import file :id.', ['id' => $result['fileId']]));

        return self::SUCCESS;
    }
}
