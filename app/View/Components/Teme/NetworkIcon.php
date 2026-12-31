<?php

/**
 * `<x-teme::network-icon name="facebook" />`: a social network's icon, the
 * one the site's own links have, for a menu, a share link or a person's link.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Site\NetworkIcons;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::network-icon name="facebook" />`: the network's icon, the same
 * one `$site->social` gives (issue 1986), in the text's colour, 1em wide and
 * hidden from screen readers: name the link beside it, or with
 * `aria-label`. Nothing for a network Teme doesn't know, or null.
 */
final class NetworkIcon extends Component
{
    /** The icon as an inline SVG, core's own markup; empty for a network Teme doesn't know. */
    public string $icon;

    /**
     * @param  string|null  $name  the network's key, as a navigation item's `network` is, such as `facebook`, `x` or `rss`
     */
    public function __construct(NetworkIcons $icons, ?string $name = null)
    {
        $this->icon = $name !== null && $icons->has($name) ? NetworkIcons::svg($icons->path($name)) : '';
    }

    public function render(): View
    {
        return view('teme::components.network-icon');
    }
}
