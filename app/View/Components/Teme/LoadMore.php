<?php

/**
 * `<x-teme::load-more>`: a link to a listing's next page that, with script, adds that page's items in place.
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
 * `<x-teme::load-more list="id" :next="$page->pagination->next" />`: a real link to the next page that, with script, fetches the page as JSON, adds its items to the list, moves the focus to the first one and says how many came.
 */
final class LoadMore extends Component
{
    /** The contract a theme's override of this component is written against (docs/guides/developers/themes/blocks.md). */
    public const int CONTRACT = 1;

    /**
     * @param  string  $list  the id of the element the items are added to
     * @param  string|null  $next  the listing's next page, as `$page->pagination->next`; nothing is drawn when null
     * @param  string  $label  the link's words; Load more by default
     */
    public function __construct(public string $list, public ?string $next = null, public string $label = '') {}

    /** The link's words. */
    public function words(): string
    {
        return $this->label === '' ? __('Load more') : $this->label;
    }

    public function render(): View
    {
        return app(ComponentOverrides::class)->render('load-more', 'teme::components.load-more', 'teme::components.load-more-script');
    }
}
