<?php

/**
 * `<x-teme::writers :limit="20" partial="partials.writers" />`: the people
 * who write for the site, for a theme's "Our writers" page or card.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Addresses\ListingTypes;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Languages\PageLanguage;
use App\Domain\Site\ListingViews;
use App\Domain\Site\ViewModels\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::writers :limit="20" />`: the people the site's published items
 * credit, each as their author page shows them, with how many items they
 * have (issue 1404). Draws the theme's own view when it names one, given
 * `$writers`, else a plain list of links; nothing when nobody has published.
 *
 * @since 3.1.0
 */
final class Writers extends Component
{
    /** The most people one list holds. */
    public const int MOST = 200;

    /** @var list<Writer> */
    public array $writers = [];

    /**
     * @param  int  $limit  how many people, from 1 to 200
     * @param  string  $order  `name` (the default), or `published` for who has the most first
     * @param  string|null  $partial  the theme's own view to draw them with, such as `partials.writers`
     */
    public function __construct(ListingViews $listings, PageLanguage $language, public int $limit = 50, public string $order = 'name', public ?string $partial = null)
    {
        // Who is listed, and how many each has, follow every item published.
        app(RenderRecord::class)->tag(...array_map(PageTags::listOf(...), ListingTypes::withArchive()));
        $this->writers = $listings->writers($limit, $order === 'published' ? 'published' : 'name', $language->stored());
    }

    public function render(): View
    {
        return view('teme::components.writers');
    }
}
