<?php

/**
 * The enabled plugin that fills the figures slot and may supply figures, or none: not collecting.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures;

use App\Domain\Plugins\Seo\SeoPlugin;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Plugins\Slots\SlotProviders;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Plugins\Capability;

final readonly class FiguresSource
{
    public function __construct(
        private SeoPlugins $plugins,
        private SlotProviders $providers,
    ) {}

    /**
     * The plugin that supplies the figures: chosen for the slot, enabled, granted figures.provide and running a HasFigures; or null.
     */
    public function chosen(): ?SeoPlugin
    {
        $able = array_filter($this->plugins->all(), fn (SeoPlugin $plugin): bool => $plugin->grants(Capability::FiguresProvide->value) && $plugin->running instanceof HasFigures);

        // Every public page asks: with no running plugin able to supply figures, the slot isn't read at all.
        if ($able === []) {
            return null;
        }

        $chosen = $this->providers->chosenFor(PluginSlots::FIGURES);

        foreach ($able as $plugin) {
            if ($plugin->name === $chosen) {
                return $plugin;
            }
        }

        return null;
    }

    /**
     * Whether a source is chosen and able: the single cheap question every screen asks first.
     */
    public function collecting(): bool
    {
        return $this->chosen() !== null;
    }
}
