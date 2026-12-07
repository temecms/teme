<?php

/**
 * Catches a relation read without an eager load, which adds a query per row
 * unnoticed. Teme's own tests refuse it outright, so the mistake fails a test.
 * Any other site that isn't in production logs a warning naming the model
 * and the relation, and still answers, so a plugin's lazy load never breaks
 * a staging or local site. Production does nothing (issue 940).
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

final class LazyLoadingGuard
{
    public static function configure(bool $production, bool $testing): void
    {
        Model::preventLazyLoading(! $production);

        if ($production || $testing) {
            Model::handleLazyLoadingViolationUsing(null);

            return;
        }

        Model::handleLazyLoadingViolationUsing(static function (Model $model, string $relation): mixed {
            Log::warning('A relation was loaded lazily, one query for each model.', [
                'model' => $model::class,
                'relation' => $relation,
            ]);

            $results = $model->{$relation}()->getResults();
            $model->setRelation($relation, $results);

            return $results;
        });
    }
}
