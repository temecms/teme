<?php

/**
 * Switches search by meaning on with a model (issue 948), or carries on a
 * paused run: the model's space is opened, building, beside the active one,
 * or is the active one when the model is the same, and the run that learns
 * the published items is queued after commit. Switching back on with the
 * model already learned costs only the items published since.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Ai\AiSettings;
use App\Domain\Meaning\EmbeddingModel;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\Jobs\BuildEmbeddings;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningRecipe;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\SpaceState;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * The Start button, and the model select's change while it is on; asks a
 * person for the password, as Settings › AI does.
 */
final class StartMeaning extends BaseOperation implements RequiresElevation
{
    public function __construct(
        private EmbeddingStore $store,
        private EmbedsTexts $texts,
        private MeaningIndex $index,
        private SettingsWriter $writer,
    ) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return $input->actorId() !== null;
    }

    protected function authorize(OperationInput $input): void
    {
        /** @var StartMeaningInput $input */
        MeaningActor::check($input->actorId);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var StartMeaningInput $input */
        if (! $this->store->available()) {
            throw ValidationException::withMessages(['model' => __('Your database doesn’t have the pgvector extension, so this can’t be switched on yet.')]);
        }

        if ($this->chosen($input->model) === null) {
            throw ValidationException::withMessages(['model' => __('Choose one of the models your AI services offer.')]);
        }
    }

    /**
     * @return array{space: int, building: bool, done: int, actor: string|null}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var StartMeaningInput $input */
        $model = $this->chosen($input->model) ?? throw ValidationException::withMessages(['model' => __('Choose one of the models your AI services offer.')]);
        $building = $this->store->buildingSpace();
        $space = $this->store->openSpace($model->provider, $model->model, $model->dimensions, MeaningRecipe::VERSION);

        // A space still being built that this change retired was never read: it goes now.
        if ($building !== null && $building->id !== $space->id && $this->store->space($building->id)?->state === SpaceState::Retired) {
            $this->store->dropSpace($building->id);
        }

        $this->writer->write(new SettingsWrite(
            group: AiSettings::KEY,
            values: [MeaningSection::ON => true, MeaningSection::MODEL => $model->ref(), MeaningSection::PAUSED => false],
            actorId: $input->actorId,
        ));

        $done = $this->store->countIn($space->id);
        $this->store->setProgress($space->id, $done, $this->index->wantedCount());

        return ['space' => $space->id, 'building' => $space->state === SpaceState::Building, 'done' => $done, 'actor' => $input->actorId];
    }

    /**
     * Queues the run for the space, which also catches up the items
     * published while it was off; only a space being built shows progress.
     *
     * @param  array{space: int, building: bool, done: int, actor: string|null}  $result
     */
    protected function afterCommit(mixed $result): void
    {
        if ($result['building']) {
            MeaningProgress::start($result['space'], $result['done']);
        }

        BuildEmbeddings::dispatch(JobActor::of($result['actor']), $result['space']);
    }

    /**
     * The model the site's AI services offer under this provider:model, or null.
     */
    private function chosen(string $ref): ?EmbeddingModel
    {
        foreach ($this->texts->models() as $model) {
            if ($model->ref() === $ref) {
                return $model;
            }
        }

        return null;
    }
}
