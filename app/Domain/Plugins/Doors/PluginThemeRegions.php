<?php

/**
 * A plugin's door to the active theme's regions with pages.insert (issue
 * 1865): each as the manifest declares it, with which of this plugin's own
 * cards it takes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Cards\Plugin\PluginCardDefinition;
use App\Domain\Cards\Plugin\PluginCards;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Themes\ActiveTheme;
use Teme\Contracts\Cards\ThemeRegion;
use Teme\Contracts\Cards\ThemeRegions;

final readonly class PluginThemeRegions implements ThemeRegions
{
    public function __construct(private string $code, private RegionDeclarations $regions, private ActiveTheme $active) {}

    public function all(): array
    {
        $theme = $this->active->get();

        if ($theme === null) {
            return [];
        }

        // A card for articles only fits no region, even one that takes every card.
        $own = array_keys(array_filter(
            app(PluginCards::class)->all(),
            fn (PluginCardDefinition $card, string $key): bool => str_starts_with($key, $this->code.':') && in_array('regions', $card->places, true),
            ARRAY_FILTER_USE_BOTH,
        ));
        $regions = [];

        foreach ($this->regions->for($theme) as $slug => $declared) {
            $taken = array_intersect($own, RegionDeclarations::names($declared['cards'], $theme->code));
            $regions[] = new ThemeRegion(
                RegionDeclarations::cardRegion($theme->code, $slug, $declared),
                $declared['label'],
                $declared['group'],
                $declared['minWidth'],
                array_values(array_map(fn (string $card): string => substr($card, strlen($this->code) + 1), $taken)),
            );
        }

        return $regions;
    }

    public function screen(): string
    {
        return route('regions.index');
    }
}
