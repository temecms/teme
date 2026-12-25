<?php

/**
 * The menus that come along when the site changes its theme.
 *
 * @package Teme
 * @since   4.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Menus;

use App\Domain\Menus\Models\Navigation;
use App\Domain\Settings\Models\SettingsChange;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Themes\Theme;

/**
 * The menus that come along when the site changes its theme (issue 1753). A
 * place is matched by its own fixed name in the two themes' manifests and by
 * nothing else, and only a place nobody has ever chosen for in the new theme
 * is filled: one chosen, or chosen and then emptied, stays as it was left.
 */
final readonly class CarriedMenus
{
    public function __construct(
        private ThemeSlotSettings $slots,
        private SettingsWriter $writer,
    ) {}

    /**
     * The menus to draft for the theme being switched to: setting key =>
     * the menu's ID. The leaving theme's own waiting choice counts, since
     * publishing the switch publishes it too.
     *
     * @return array<string, string>
     */
    public function toDraft(string $leaving, Theme $arriving): array
    {
        $from = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($leaving));

        if ($from === null || $leaving === $arriving->code) {
            return [];
        }

        $to = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($arriving->code));
        $shown = [...$from->overrides, ...($from->draft_values ?? [])];
        $chosen = [...($to->overrides ?? []), ...($to->draft_values ?? [])];
        $menus = [];

        foreach (array_keys($arriving->manifest?->navigations() ?? []) as $slot) {
            $key = ThemeSlotSettings::settingKey($slot);
            $menu = $shown[$key] ?? '';

            if (is_string($menu) && $menu !== '' && ! array_key_exists($key, $chosen) && ! $this->everChosen($arriving->code, $key)) {
                $menus[$key] = $menu;
            }
        }

        // A menu since deleted is not carried: its place stays empty.
        $existing = $menus === [] ? [] : Navigation::query()->whereKey(array_values($menus))->pluck('id')->all();

        return array_filter($menus, fn (string $menu): bool => in_array($menu, $existing, true));
    }

    /**
     * The other languages' menus, which have no draft: once the switch is
     * live, each place that shows the same menu as in the theme left behind
     * takes that theme's menu for each language too, unless it has its own.
     */
    public function carryLanguages(string $leaving, Theme $arriving, ?string $actorId): void
    {
        $from = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($leaving));
        $to = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($arriving->code));

        if ($from === null || $to === null || $leaving === $arriving->code) {
            return;
        }

        foreach ($from->translations ?? [] as $language => $words) {
            $menus = [];

            foreach (array_keys($arriving->manifest?->navigations() ?? []) as $slot) {
                $key = ThemeSlotSettings::settingKey($slot);
                $menu = $words[$key] ?? null;

                if (is_string($menu) && $menu !== ''
                    && ($to->overrides[$key] ?? '') === ($from->overrides[$key] ?? '')
                    && ! isset($to->translations[$language][$key])
                    && ! $this->everChosen($arriving->code, "{$language}.{$key}")
                    && Navigation::query()->whereKey($menu)->exists()) {
                    $menus[$key] = $menu;
                }
            }

            if ($menus !== []) {
                $this->writer->writeTranslations($to->group_key, (string) $language, $menus, [], null, $actorId);
            }
        }
    }

    /**
     * What the switch did, for the message that says the theme is live:
     * whether any menu came along, and the labels of the places showing none.
     * A site with no menu at all has nothing to put there, so none is named.
     *
     * @return array{carried: int, empty: list<string>}
     */
    public function report(string $leaving, Theme $arriving): array
    {
        $before = SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($leaving))->overrides ?? [];
        $labels = $arriving->manifest?->navigations() ?? [];
        $carried = 0;
        $empty = [];

        foreach ($this->slots->bound($arriving) as $slot => $menu) {
            if ($menu === null) {
                $empty[] = $labels[$slot];
            } elseif (($before[ThemeSlotSettings::settingKey($slot)] ?? null) === $menu) {
                $carried++;
            }
        }

        return ['carried' => $carried, 'empty' => $empty !== [] && Navigation::query()->exists() ? $empty : []];
    }

    private function everChosen(string $theme, string $key): bool
    {
        return SettingsChange::query()
            ->where('group_key', ThemeSlotSettings::groupKey($theme))
            ->whereJsonContains('changed_keys', $key)
            ->exists();
    }
}
