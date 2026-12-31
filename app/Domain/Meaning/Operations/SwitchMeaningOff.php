<?php

/**
 * Switches search by meaning off (issue 948), asked each time: keep what was
 * learned, so switching back on is instant and free, or remove it, which
 * deletes every space and its vectors, so starting again costs the first run
 * again. Plugins get no hits while it is off.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Ai\AiSettings;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\SwitchMeaningOffInput;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

/**
 * The switch's off, with the choice to keep or remove; asks a person for the
 * password, as Settings › AI does.
 */
final class SwitchMeaningOff extends BaseOperation implements RequiresElevation
{
    public function __construct(private EmbeddingStore $store, private SettingsWriter $writer) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return $input->actorId() !== null;
    }

    protected function authorize(OperationInput $input): void
    {
        /** @var SwitchMeaningOffInput $input */
        MeaningActor::check($input->actorId);
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return array{removed: int} how many spaces were removed
     */
    protected function perform(OperationInput $input): array
    {
        /** @var SwitchMeaningOffInput $input */
        $this->writer->write(new SettingsWrite(
            group: AiSettings::KEY,
            values: [MeaningSection::ON => false, MeaningSection::PAUSED => false],
            actorId: $input->actorId,
        ));

        $removed = 0;

        if (! $input->keep && $this->store->available()) {
            // Those of a model used before too, which are otherwise kept for a week (issue 1727).
            $spaces = [$this->store->buildingSpace()?->id, $this->store->activeSpace()?->id, ...$this->store->retiredBefore(now()->addMinute())];

            foreach (array_unique(array_filter($spaces, is_int(...))) as $space) {
                $this->store->dropSpace($space);
                $removed++;
            }
        }

        return ['removed' => $removed];
    }

    protected function afterCommit(mixed $result): void
    {
        MeaningProgress::end();
    }
}
