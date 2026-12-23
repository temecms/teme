<?php

/**
 * The picture pass's own part of the settings: the old site's icon, logo and
 * default social image, once their files are here. An import that brings
 * its articles first writes its settings before any picture has come.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Settings;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\ImportSettings;
use App\Domain\Import\Operations\Input\ImportSettingsInput;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\RunsInMediaPass;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Source\SourceReader;
use Illuminate\Validation\ValidationException;

final readonly class SettingPicturesStep implements RunsInMediaPass, StepPhase
{
    public function __construct(private SiteSettingsStep $settings) {}

    public function key(): string
    {
        return 'setting-pictures';
    }

    public function order(): int
    {
        return 1265;
    }

    public function label(): string
    {
        return 'Logo and icon';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return false;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        // An export file doesn't say which picture was which.
        if ($context->readsFile() || LeftBehind::of($context->choices)->has(LeftBehind::SETTINGS)) {
            return StepResult::done();
        }

        $answer = $reader->whole('settings');
        [$values, $messages] = $this->settings->pictures(
            is_array($answer['options'] ?? null) ? $answer['options'] : [],
            is_string($answer['seo_plugin'] ?? null) ? $answer['seo_plugin'] : null,
            $context->sourceId,
        );

        foreach ($values as $group => $groupValues) {
            try {
                app(ImportSettings::class)->execute(new ImportSettingsInput($context->sourceId, $context->runId, SiteSettingsStep::OBJECT, [$group => $groupValues], $context->actorId()));
            } catch (ValidationException) {
                // One Teme refuses leaves the rest, as the settings step does.
                continue;
            }
        }

        return StepResult::done($messages);
    }
}
