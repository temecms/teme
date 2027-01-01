<?php

/**
 * What the design Operations share: who may change the site's design, which
 * settings groups are part of it, and how a group's draft is taken and
 * cleared.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design\Operations\Concerns;

use App\Domain\Design\Contrast;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\DraftedWords;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingRules;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Themes\ManifestValidator;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeRegistry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingType;

trait ManagesDesign
{
    private const string DESIGN_GROUP = 'design';

    private function authorizeDesign(OperationInput $input): void
    {
        $actorId = $input->actorId();
        $actor = $actorId === null ? null : User::query()->find($actorId);

        if ($actor === null || ! $actor->can('settings.design.manage')) {
            throw new AuthorizationException('Not permitted to change the site\'s design.');
        }
    }

    /**
     * Whether a group is part of Settings › Design: the site's `design`
     * group, or a theme's own.
     */
    private function isDesignGroup(string $group): bool
    {
        return $group === self::DESIGN_GROUP || str_starts_with($group, ThemeSlotSettings::GROUP_PREFIX);
    }

    /**
     * One group's values against what each setting takes now, keyed by
     * setting key. One group at a time: a group key such as theme.good has a
     * dot, which the validator would read as nesting.
     *
     * @param  array<array-key, mixed>  $values  a key that is no setting, or a secret, is left out; words in another language are checked as their setting is
     */
    private function valuesValidator(SettingsGroup $definition, array $values): Validator
    {
        $rules = [];
        $labels = [];

        foreach (array_keys($values) as $key) {
            $key = (string) $key;
            $setting = $definition->setting(DraftedWords::split($key)[0] ?? $key);

            if ($setting === null || $setting->type === SettingType::Secret) {
                continue;
            }

            $rules[$key] = SettingRules::for($setting);
            $labels[$key] = $setting->label;

            // A repeater's items and fields, as SettingRules::validateValues
            // does for live settings (theme links among them).
            if ($setting->type === SettingType::Repeater) {
                $rules["{$key}.*"] = ['array'];

                foreach ($setting->fields as $field) {
                    $rules["{$key}.*.{$field->key}"] = SettingRules::for($field);
                    $labels["{$key}.*.{$field->key}"] = $field->label;
                }
            }
        }

        return ValidatorFacade::make($values, $rules, attributes: $labels);
    }

    /**
     * Each theme group's keys whose manifest type is menu.
     *
     * @param  array<array-key, array-key>  $groups
     *
     * @return array<string, list<string>>
     */
    private function menuSettingKeys(ThemeRegistry $themes, array $groups): array
    {
        $keys = [];

        foreach ($groups as $group) {
            $group = (string) $group;

            if (! str_starts_with($group, ThemeSlotSettings::GROUP_PREFIX)) {
                continue;
            }

            $theme = $themes->find(substr($group, strlen(ThemeSlotSettings::GROUP_PREFIX)));

            foreach ($theme?->manifest?->settings() ?? [] as $setting) {
                if (($setting['type'] ?? null) === 'menu' && is_string($setting['key'] ?? null)) {
                    $keys[$group][] = $setting['key'];
                }
            }
        }

        return $keys;
    }

    /**
     * The light background a brand colour has to be read against: the
     * theme's, or, where the theme draws its accent in the brand colour, the
     * chosen style's over it, as the page is drawn (issue 1517). Core's own
     * for a theme that can't be used.
     *
     * @param  array<string, mixed>  $changes  what this save says of the theme's own settings
     */
    private function accentBase(SettingsRegistry $registry, ?Theme $theme, array $changes = [], bool $drafted = true): string
    {
        $manifest = $theme !== null && $theme->usable() ? $theme->manifest : null;
        $styles = $manifest?->styles() ?? [];

        if ($theme === null || $styles === []) {
            return Contrast::bases($manifest)['light'];
        }

        $group = ThemeSlotSettings::groupKey($theme->code);
        $record = SettingsGroupRecord::query()->find($group);
        $values = [...($record->overrides ?? []), ...($drafted ? ($record->draft_values ?? []) : []), ...$changes];
        $usesBrand = $values['use_brand_colour'] ?? $registry->find($group)?->setting('use_brand_colour')?->default;
        $chosen = $values[ManifestValidator::STYLE_SETTING] ?? null;
        $style = is_string($chosen) && array_key_exists($chosen, $styles) ? $chosen : array_key_first($styles);

        return Contrast::bases($manifest, $usesBrand === true ? $style : null)['light'];
    }

    /**
     * Every design and theme row holding a draft, locked before it is read.
     *
     * @return Collection<int, SettingsGroupRecord>
     */
    private function lockedDrafts(): Collection
    {
        return SettingsGroupRecord::query()
            ->whereNotNull('draft_values')
            ->where(fn (Builder $query) => $query->where('group_key', self::DESIGN_GROUP)->orWhere('group_key', 'like', ThemeSlotSettings::GROUP_PREFIX.'%'))
            ->orderBy('group_key')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Clears a row's draft. A row that exists only for its draft, version 0,
     * goes, as SettingsWriter deletes a group it made for nothing. The live
     * columns, `updated_at` among them, are left alone.
     */
    private function clearDraft(SettingsGroupRecord $record): void
    {
        if ($record->version === 0) {
            $record->delete();

            return;
        }

        $record->draft_values = null;
        $record->draft_updated_by = null;
        $record->draft_updated_at = null;
        $record->timestamps = false;
        $record->save();
    }
}
