<?php

/**
 * One of the site's social links, for a theme to draw.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use Illuminate\Support\HtmlString;

/**
 * One of the site's social links (issue 1345), from `$site->social`, in the
 * order someone put them in under Settings › General.
 */
final readonly class SocialLink
{
    /**
     * @param  string  $url  the whole address
     * @param  string  $name  what to call it: the name given to it, else the network's, else the address's host
     * @param  string|null  $network  the network's key, as a navigation item's `network` is; null for any other site
     * @param  string  $path  the icon's outline, on a 24 by 24 grid
     */
    public function __construct(
        public string $url,
        public string $name,
        public ?string $network,
        private string $path,
    ) {}

    /**
     * The network's icon as an inline SVG in the text's colour, 1em wide and hidden from screen readers: name the link beside it, or with `aria-label`.
     */
    public function icon(): HtmlString
    {
        return new HtmlString('<svg class="teme-social-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true" focusable="false"><path fill-rule="evenodd" d="'.$this->path.'"/></svg>');
    }
}
