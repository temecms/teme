<?php

/**
 * Pauses the run that learns the published items (issue 948): what is done
 * is kept, the run stops before its next batch, and Start carries it on.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Ai\AiSettings;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\MeaningActorInput;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use Teme\Contracts\Operations\OperationInput;

/**
 * The Pause button: marks the run paused; it spends nothing, so it asks for
 * no password.
 */
final class PauseMeaning extends BaseOperation
{
    public function __construct(private SettingsWriter $writer) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var MeaningActorInput $input */
        MeaningActor::check($input->actorId);
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): bool
    {
        /** @var MeaningActorInput $input */
        $this->writer->write(new SettingsWrite(
            group: AiSettings::KEY,
            values: [MeaningSection::PAUSED => true],
            actorId: $input->actorId,
        ));

        return true;
    }

    protected function afterCommit(mixed $result): void
    {
        MeaningProgress::end();
    }
}
