<?php

/**
 * `<x-teme::menu-toggle>`: a button that opens and folds a panel, such as a theme's menu on a phone.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Themes\ComponentOverrides;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::menu-toggle controls="id" />`: a button that opens and folds the panel it names, moving the focus into the panel and back, and folding it on Escape. It is drawn hidden and shown by core's script, so with no script the panel stays open as drawn.
 */
final class MenuToggle extends Component
{
    /** The contract a theme's override of this component is written against (docs/guides/developers/themes/blocks.md). */
    public const int CONTRACT = 1;

    /**
     * @param  string  $controls  the id of the panel the button opens: always in the page, so with no script it stays open as drawn
     * @param  string  $label  the button's words; the word Menu by default
     */
    public function __construct(public string $controls, public string $label = '') {}

    /** The button's words. */
    public function words(): string
    {
        return $this->label === '' ? __('Menu') : $this->label;
    }

    public function render(): View
    {
        return app(ComponentOverrides::class)->render('menu-toggle', 'teme::components.menu-toggle', 'teme::components.menu-toggle-script');
    }
}
