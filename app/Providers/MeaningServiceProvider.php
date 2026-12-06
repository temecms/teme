<?php

/**
 * Search by meaning's store (issue 948): where the site's vectors are kept
 * and read, bound once per request or job, so it looks for pgvector once;
 * and the doctor's word on whether pgvector is there.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Deployment\Health\Checks\Pgvector;
use App\Domain\Deployment\Health\Doctor;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Store\PostgresEmbeddingStore;
use Illuminate\Support\ServiceProvider;

final class MeaningServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(EmbeddingStore::class, PostgresEmbeddingStore::class);
    }

    public function boot(): void
    {
        $this->app->make(Doctor::class)->register('pgvector', Pgvector::class);
    }
}
