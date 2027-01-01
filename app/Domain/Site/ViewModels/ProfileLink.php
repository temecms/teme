<?php

/**
 * A link a person chose to show on their public author page.
 *
 * @package Teme
 * @since   1.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Site\NetworkIcons;

/**
 * A link a person chose to show on their public author page.
 */
final readonly class ProfileLink
{
    /**
     * @param  string  $label  what the link is called, as the person wrote it
     * @param  string  $url  the address it leads to, an https:// or http:// address on another site
     * @param  string|null  $network  the network's key, as one of the site's social links' `network` is; null for any other site
     */
    public function __construct(
        public string $label,
        public string $url,
        public ?string $network = null,
    ) {}

    /**
     * The network's icon as an inline SVG in the text's colour, 1em wide and hidden from screen readers, a plain link's for any other site: name the link beside it, or with `aria-label`. It is core's own markup, so print it unescaped.
     *
     * @since 5.0.0
     */
    public function icon(): string
    {
        return NetworkIcons::svg(app(NetworkIcons::class)->path($this->network));
    }
}
