<?php

/**
 * `<x-teme::share>`: the native share sheet, or a copied link where there is none.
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
 * `<x-teme::share />`: the browser's share sheet where it has one, else a button that copies the link. With no script it is a plain link to the page.
 */
final class Share extends Component
{
    /** The contract a theme's override of this component is written against (docs/guides/developers/themes/blocks.md). */
    public const int CONTRACT = 1;

    /** The address shared, as a site-relative path or an address made at render time. */
    public string $url;

    /**
     * @param  string  $title  what the share sheet is told the page is called
     * @param  string|null  $url  the address to share; this page's by default
     * @param  string  $label  the button's words; Share by default
     */
    public function __construct(public string $title = '', ?string $url = null, public string $label = '')
    {
        $this->url = $url ?? request()->getPathInfo();
    }

    /** The button's words. */
    public function words(): string
    {
        return $this->label === '' ? __('Share') : $this->label;
    }

    public function render(): View
    {
        return app(ComponentOverrides::class)->render('share', 'teme::components.share', 'teme::components.share-script');
    }
}
