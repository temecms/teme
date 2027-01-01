<?php

/**
 * `<x-teme::icon name="utensils" />`: one of core's icons, for a menu item
 * someone chose an icon for, or anywhere else in a theme.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Site\Icons;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::icon :name="$item['icon']" />`: one of core's icons (issue
 * 1412), as an inline SVG in the text's colour, 1em wide and hidden from
 * screen readers: name the link beside it, or with `aria-label`. Nothing
 * for null, or a name core has no icon for.
 */
final class Icon extends Component
{
    /** The icon as an inline SVG, core's own markup; empty when there is none. */
    public string $icon;

    /**
     * @param  string|null  $name  the icon's name, as a navigation item's `icon` is, such as `utensils`: a name in the Lucide set
     */
    public function __construct(Icons $icons, ?string $name = null)
    {
        $this->icon = $name === null ? '' : $icons->svg($name);
    }

    public function render(): View
    {
        return view('teme::components.icon');
    }
}
