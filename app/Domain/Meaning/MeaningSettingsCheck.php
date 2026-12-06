<?php

/**
 * Keeps the Meaning section's three settings to their own Operations
 * (issue 948): Settings › AI's Save, or any other write through the
 * generic settings Operation, may send them only as they are.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Ai\AiSettings;
use App\Domain\Settings\SettingsCheck;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Refuses a change to on, model or paused that doesn't come from Start,
 * Pause or switching off.
 */
final readonly class MeaningSettingsCheck implements SettingsCheck
{
    public function __construct(private SettingsReader $settings) {}

    public function group(): string
    {
        return AiSettings::KEY;
    }

    public function problems(array $values): array
    {
        $problems = [];
        $now = [
            MeaningSection::ON => $this->settings->bool(AiSettings::KEY, MeaningSection::ON),
            MeaningSection::MODEL => $this->settings->string(AiSettings::KEY, MeaningSection::MODEL),
            MeaningSection::PAUSED => $this->settings->bool(AiSettings::KEY, MeaningSection::PAUSED),
        ];

        foreach ($now as $key => $value) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $sent = is_bool($value) ? filter_var($values[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : (is_string($values[$key]) ? trim($values[$key]) : $values[$key]);

            if ($sent !== $value) {
                $problems["values.{$key}"] = __('Meaning changes only with its own buttons, under Settings › AI.');
            }
        }

        return $problems;
    }
}
