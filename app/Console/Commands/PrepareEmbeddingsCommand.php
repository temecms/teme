<?php

/**
 * teme:embeddings:prepare — makes the tables search by meaning keeps, once a
 * superuser has installed pgvector in the site's database (issue 948). Run it
 * once after installing the extension; running it again changes nothing.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Meaning\Operations\Input\PrepareEmbeddingsInput;
use App\Domain\Meaning\Operations\PrepareEmbeddings;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class PrepareEmbeddingsCommand extends Command
{
    /** @var string */
    protected $signature = 'teme:embeddings:prepare';

    /** @var string */
    protected $description = 'Make the tables search by meaning keeps, once pgvector is installed in the database';

    public function handle(PrepareEmbeddings $prepare): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        if ($prepare->execute(new PrepareEmbeddingsInput) === PrepareEmbeddings::NO_EXTENSION) {
            $this->error('pgvector isn\'t installed in this database, so there is nothing to prepare. docs/guides/operators/database.md says how to install it.');

            return self::FAILURE;
        }

        $this->info('The tables for search by meaning are ready.');

        return self::SUCCESS;
    }
}
