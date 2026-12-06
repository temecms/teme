<?php

/**
 * Registers what Teme embeds and when (issue 948): the recipe, the Meaning
 * section of Settings › AI, and, for a site where nothing else binds them,
 * an embedding store that isn't available and an embeddings call with no
 * model, so publishing works the same without them.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Ai\AiSettings;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\MeaningRecipe;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\MeaningSettingsCheck;
use App\Domain\Meaning\NoEmbeddingModels;
use App\Domain\Meaning\NoEmbeddingStore;
use App\Domain\Meaning\PublishedTextRecipe;
use App\Domain\Settings\SettingsCheck;
use Illuminate\Support\ServiceProvider;

final class MeaningIndexServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MeaningRecipe::class, PublishedTextRecipe::class);
        $this->app->tag([MeaningSection::class], AiSettings::SECTIONS);
        $this->app->tag([MeaningSettingsCheck::class], SettingsCheck::TAG);
    }

    public function boot(): void
    {
        // In boot, so the store's and the call's own providers, registered in register(), win.
        if (! $this->app->bound(EmbeddingStore::class)) {
            $this->app->bind(EmbeddingStore::class, NoEmbeddingStore::class);
        }

        if (! $this->app->bound(EmbedsTexts::class)) {
            $this->app->bind(EmbedsTexts::class, NoEmbeddingModels::class);
        }
    }
}
