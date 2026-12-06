<?php

/**
 * Starts, or carries on, the run that learns the published items (issue
 * 948), as the operator: with the model already chosen in Settings › AI, or
 * one named. The run goes on in the queue.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * php artisan teme:embeddings:build, the Start button at the shell.
 */
final class BuildMeaning extends Command
{
    /** @var string */
    protected $signature = 'teme:embeddings:build {--model= : The model to use, written provider:model; the one chosen in Settings › AI when left out}';

    /** @var string */
    protected $description = 'Learn what each published item is about, for search by meaning, with the model chosen in Settings › AI';

    public function handle(StartMeaning $start): int
    {
        // The operator, as teme:trash:purge is (operations.md, The operator).
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        $model = trim((string) $this->option('model'));
        $model = $model === '' ? MeaningSection::model() : $model;

        if ($model === null) {
            $this->error(__('Choose a model in Settings › AI first, or name one with --model.'));

            return self::FAILURE;
        }

        try {
            $start->execute(new StartMeaningInput($model, actorId: null));
        } catch (ValidationException $refused) {
            $this->error((string) collect($refused->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info(__('Started. It carries on in the background, as the queue runs.'));

        return self::SUCCESS;
    }
}
