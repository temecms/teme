<?php

/**
 * `teme:import:convert-blocks`: converts every imported block or shortcode of
 * one name with the plugin that takes it over, as the operator (issue 970).
 * Each article gets a new revision as an administrator, so what was there
 * stays in History; the work is queued and shows on Tools > Jobs.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockHolders;
use App\Domain\Plugins\Operations\ConvertImportedBlocks;
use App\Domain\Plugins\Operations\Input\ConvertImportedBlocksInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class ConvertImportedBlocksCommand extends Command
{
    /** @var string */
    protected $signature = 'teme:import:convert-blocks {plugin : The plugin’s code} {kind : block or shortcode} {name : The block or shortcode’s name} {--as= : The email of the administrator the new revisions are saved as (the first administrator by default)}';

    /** @var string */
    protected $description = 'Convert every imported block or shortcode of one name with the plugin that takes it over';

    public function handle(ConvertImportedBlocks $convert): int
    {
        $as = (string) $this->option('as');
        $actor = $as !== ''
            ? User::query()->where('email', $as)->first()
            : User::role('administrator')->orderBy('id')->first();

        if ($actor === null) {
            $this->components->error(__('No administrator to save the new revisions as.'));

            return self::FAILURE;
        }

        $kind = (string) $this->argument('kind');
        $name = (string) $this->argument('name');
        $waiting = ImportedBlockHolders::blocks($kind, $name);

        // The operator (docs/architecture/operations.md, The operator).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        try {
            $convert->execute(new ConvertImportedBlocksInput((string) $this->argument('plugin'), $kind, $name, (string) $actor->id));
        } catch (ValidationException $refused) {
            $this->components->error(implode(' ', array_merge(...array_values($refused->errors()))));

            return self::FAILURE;
        }

        $this->components->info(__('Converting :count “:name” blocks. Follow it on Tools > Jobs.', ['count' => number_format($waiting), 'name' => $name]));

        return self::SUCCESS;
    }
}
