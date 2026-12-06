<?php

/**
 * Settings › AI's Meaning section (issue 948): whether Teme keeps a vector
 * for each published item, the model that makes them, and whether a person
 * paused the first run. Its own screen changes them, each through an
 * Operation, never the page's Save.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiSettingsSection;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

/**
 * The Meaning section of Settings › AI, after Limits, and the reads of its
 * three settings.
 */
final class MeaningSection implements AiSettingsSection
{
    public const string ON = 'meaning_on';

    public const string MODEL = 'meaning_model';

    public const string PAUSED = 'meaning_paused';

    public function order(): int
    {
        return 400;
    }

    public function key(): string
    {
        return 'meaning';
    }

    public function label(): string
    {
        return __('Meaning');
    }

    public function settings(): array
    {
        return [
            Setting::boolean(self::ON, __('Learn what each published item is about'), __('Keeps a vector for each published item, so plugins can find items close in meaning.'), '1.19.0')
                ->default(false),
            Setting::text(self::MODEL, __('Model for meaning'), __('The provider and model that make the vectors, written provider:model.'), '1.19.0')
                ->maxLength(200),
            Setting::boolean(self::PAUSED, __('First run paused'), __('Whether a person paused learning the published items.'), '1.19.0')
                ->default(false),
        ];
    }

    /**
     * Returns whether a person switched it on.
     */
    public static function on(): bool
    {
        return app(SettingsReader::class)->bool(AiSettings::KEY, self::ON);
    }

    /**
     * Returns the chosen model as provider:model, or null when none is.
     */
    public static function model(): ?string
    {
        $model = trim(app(SettingsReader::class)->string(AiSettings::KEY, self::MODEL));

        return $model === '' ? null : $model;
    }

    /**
     * Returns whether a person paused the run that is learning the items.
     */
    public static function paused(): bool
    {
        return app(SettingsReader::class)->bool(AiSettings::KEY, self::PAUSED);
    }
}
