<?php

/**
 * `<x-teme::search-overlay>`: a search form whose suggestions open in a listbox as a visitor types.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Languages\PageLanguage;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Search\Suggestions;
use App\Domain\Themes\ComponentOverrides;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::search-overlay />`: a plain search form that, with script, lists suggestions from core's suggestions address in a listbox the arrow keys walk. With no script it is the ordinary search.
 */
final class SearchOverlay extends Component
{
    /** The contract a theme's override of this component is written against (docs/guides/developers/themes/blocks.md). */
    public const int CONTRACT = 1;

    /** The page's language tag, which the suggestions are asked for. */
    public string $language;

    /** Where the suggestions are asked for, as a site-relative address. */
    public string $suggestions;

    /** Where the plain search goes. */
    public string $action;

    /**
     * @param  string|null  $action  where the plain search goes; by default the home page of the page's language, whose items it searches
     * @param  string  $value  what the field holds to begin with
     * @param  string  $id  the field's id, which its list's is made from: give each search on a page its own
     */
    public function __construct(?string $action = null, public string $value = '', public string $id = 'teme-search')
    {
        $this->language = app(PageLanguage::class)->tag();
        $prefix = app(SiteLanguages::class)->prefix($this->language);
        $this->action = $action ?? ($prefix === '' ? '/' : "/{$prefix}/");
        $this->suggestions = route('teme.suggest', [], false);
    }

    /** The fewest characters before a suggestion is asked for. */
    public function least(): int
    {
        return Suggestions::LEAST_CHARACTERS;
    }

    public function render(): View
    {
        return app(ComponentOverrides::class)->render('search-overlay', 'teme::components.search-overlay', 'teme::components.search-overlay-script');
    }
}
