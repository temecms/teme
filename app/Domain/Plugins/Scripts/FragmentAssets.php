<?php

/**
 * The plugin stylesheets and scripts a page fragment needs for the plugin outputs it drew, such as a
 * region that waits for a viewport width, as one `<template data-teme-assets>` core's regions script
 * reads: it moves each stylesheet into the head and adds each script once. The links are those the
 * page itself would give, so they keep the theme's switches, site.scripts and the enabled state
 * (docs/guides/developers/plugins/styles.md).
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Scripts;

use App\Domain\Plugins\Styles\PluginStyles;

final readonly class FragmentAssets
{
    public function __construct(
        private PluginStyles $styles,
        private PluginScripts $scripts,
    ) {}

    /**
     * The template holding a link for each stylesheet and a module script for each script of the
     * outputs drawn since the fragment started, or '' when none has any.
     */
    public function html(): string
    {
        $tags = '';

        foreach ($this->styles->links() as $style) {
            $tags .= '<link rel="stylesheet" href="'.e($style['href']).'" data-teme-plugin-style="'.e($style['key']).'">';
        }

        foreach ($this->scripts->links() as $script) {
            $tags .= ($script['held'] ?? false) ? PluginScripts::tag($script) : '<script type="module" src="'.e($script['href']).'" data-teme-plugin-script="'.e($script['key']).'"></script>';
        }

        return $tags === '' ? '' : '<template data-teme-assets>'.$tags.'</template>';
    }
}
