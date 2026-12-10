<?php

/**
 * `<x-teme::scheme-switch>`: light, dark or system, remembered by the reader's browser.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Design\SiteDesign;
use App\Domain\Themes\ComponentOverrides;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::scheme-switch />`: choose light, dark or the reader's system, remembered in the browser. Drawn only where the theme's `color_scheme` is auto; a theme that fixes one scheme gets nothing.
 */
final class SchemeSwitch extends Component
{
    /** The contract a theme's override of this component is written against (docs/guides/developers/themes/blocks.md). */
    public const int CONTRACT = 1;

    /** Whether the theme leaves the scheme to the reader: drawn only when its `color_scheme` is auto. */
    public bool $offered;

    public function __construct(SiteDesign $design)
    {
        $this->offered = $design->scheme() === 'auto';
    }

    public function render(): View
    {
        return app(ComponentOverrides::class)->render('scheme-switch', 'teme::components.scheme-switch', 'teme::components.scheme-switch-script');
    }
}
