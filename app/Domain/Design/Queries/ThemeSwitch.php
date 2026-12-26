<?php

/**
 * What switching the site to another theme does, for the question asked
 * before it (issues 1750 and 1757): the menu each of its places will show,
 * what can be copied into its regions, and the design changes that go live
 * with it.
 *
 * @package Teme
 * @since   4.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Menus\CarriedMenus;
use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Plugins\ManifestText;
use App\Domain\Regions\CarriedRegions;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Themes\Theme;
use App\Domain\Types\CoreTypes;
use App\Models\User;

/**
 * @phpstan-type Switch array{menus: list<array{key: string, label: string, menu: string|null}>, copy: list<array{key: string, label: string, whole: bool}>, kept: list<string>, waiting: int}
 */
final readonly class ThemeSwitch
{
    public function __construct(private CarriedMenus $menus, private CarriedRegions $regions) {}

    /**
     * For each of these themes, what a switch from the one in use would do.
     *
     * @param  list<Theme>  $arriving
     *
     * @return array<string, Switch> by the theme's code
     */
    public function all(?Theme $leaving, array $arriving, ?User $person): array
    {
        $names = Navigation::query()->pluck('name', 'id');
        $switches = [];

        foreach ($arriving as $theme) {
            $places = $leaving === null || $person?->can('create', [Content::class, CoreTypes::REGION]) !== true
                ? ['copy' => [], 'kept' => []]
                : $this->regions->offered($leaving, $theme);

            $switches[$theme->code] = [
                'menus' => $this->places($leaving, $theme, $names->all()),
                ...$places,
                'waiting' => $this->waiting($theme),
            ];
        }

        return $switches;
    }

    /**
     * The theme's menu places, each with the name of the menu it will show, null for none.
     *
     * @param  array<string, string>  $names  every menu's name, by its ID
     *
     * @return list<array{key: string, label: string, menu: string|null}>
     */
    private function places(?Theme $leaving, Theme $theme, array $names): array
    {
        $record = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($theme->code));
        $shown = [
            ...($leaving === null ? [] : $this->menus->toDraft($leaving->code, $theme)),
            ...($record->overrides ?? []),
            ...($record->draft_values ?? []),
        ];
        $words = ManifestText::in($theme->path);
        $places = [];

        foreach ($theme->manifest?->navigations() ?? [] as $slot => $label) {
            $key = ThemeSlotSettings::settingKey($slot);
            $menu = $shown[$key] ?? '';

            $places[] = ['key' => $key, 'label' => $words->text($label, app()->getLocale()), 'menu' => is_string($menu) ? ($names[$menu] ?? null) : null];
        }

        return $places;
    }

    /** How many saved design changes go live with the switch, beside this theme's own and the switch itself. */
    private function waiting(Theme $theme): int
    {
        return SettingsGroupRecord::query()
            ->whereNotNull('draft_values')
            ->where(fn ($query) => $query->where('group_key', DesignScreen::DESIGN_GROUP)->orWhere('group_key', 'like', ThemeSlotSettings::GROUP_PREFIX.'%'))
            ->where('group_key', '!=', ThemeSlotSettings::groupKey($theme->code))
            ->get()
            ->sum(fn (SettingsGroupRecord $record): int => count(array_diff_key($record->draft_values ?? [], $record->group_key === DesignScreen::DESIGN_GROUP ? ['theme' => true] : [])));
    }
}
