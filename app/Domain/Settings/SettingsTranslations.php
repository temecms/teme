<?php

/**
 * A settings group's words in one other language, for the screens that
 * write them (I-3360): the words saved for it, the default language's
 * beside them, and the version a save is checked against. Reads only.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Settings\Models\SettingsGroupRecord;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Teme\Contracts\Settings\SettingType;

final readonly class SettingsTranslations
{
    public function __construct(private SettingsRegistry $registry) {}

    /**
     * Each other language's words in this group, by language tag, from the
     * settings' cache: what a page draws from. For a part that must know a
     * language's own words from the default's shown in their place, such as
     * the home page's description. Not on SettingsRepository, which plugins
     * are given as their reader.
     *
     * @return array<string, array<string, mixed>>
     *
     * @since 5.0.0
     */
    public static function stored(string $group): array
    {
        /** @var array<string, array<string, mixed>> */
        return Cache::memo()->rememberForever(
            SettingsRepository::cacheKey($group, translations: true),
            fn (): array => SettingsGroupRecord::query()->find($group)->translations ?? [],
        );
    }

    /**
     * What stored() answers, with the drafts of a design preview over it: a
     * drafted empty box takes that language's words out (issue 1940).
     *
     * @return array<string, array<string, mixed>>
     *
     * @since 5.0.0
     */
    public static function shown(string $group): array
    {
        $words = self::stored($group);

        // Asked for at each read: what the settings' cache holds outlives a request.
        foreach (DesignPreview::covers($group) ? DraftedWords::in(app(DesignPreview::class)->draft($group)) : [] as $language => $drafted) {
            $words[$language] = array_filter([...($words[$language] ?? []), ...$drafted], fn (mixed $value): bool => $value !== '');
        }

        return $words;
    }

    /**
     * The group's words in this language, keyed by setting; the default
     * language's values of the same settings; and the group's version.
     *
     * @return array{values: array<string, mixed>, defaults: array<string, mixed>, version: int}
     */
    public function of(string $group, string $language): array
    {
        $definition = $this->registry->find($group) ?? throw new InvalidArgumentException("Unknown settings group [{$group}].");
        $record = SettingsGroupRecord::query()->find($group);
        $overrides = $record->overrides ?? [];
        $saved = $record->translations[$language] ?? [];
        $values = [];
        $defaults = [];

        foreach ($definition->settings as $setting) {
            if ($setting->type === SettingType::Secret || ! TranslatableSettings::has($group, $setting->key)) {
                continue;
            }

            $defaults[$setting->key] = array_key_exists($setting->key, $overrides) ? $overrides[$setting->key] : $setting->default;

            if (array_key_exists($setting->key, $saved)) {
                $values[$setting->key] = $saved[$setting->key];
            }
        }

        return ['values' => $values, 'defaults' => $defaults, 'version' => (int) ($record->version ?? 0)];
    }
}
