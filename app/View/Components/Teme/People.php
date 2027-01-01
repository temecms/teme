<?php

/**
 * `<x-teme::people :people="$page->authors" />`: people's names joined as
 * the page's language writes a list, each a link to their page when they
 * have one, for a byline.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Site\NameList;
use App\Domain\Site\ViewModels\Person;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::people :people="$page->authors" />`: the names of these people
 * joined as the page's language writes a list, such as "Ada Bello, Mara
 * Linden and Tunde Ajayi" (issue 1968). Each is a link to their page when
 * they have one; `:links="false"` prints the names alone, for use inside a
 * link. Nothing for nobody.
 */
final class People extends Component
{
    /** The names, joined, as HTML: each one escaped. */
    public string $names;

    /**
     * @param  array<Person>  $people  the people, as `$page->authors` or `$item->authors` gives them
     * @param  bool  $links  whether a name links to that person's page
     */
    public function __construct(array $people, bool $links = true)
    {
        $this->names = NameList::join(array_map(
            fn (Person $person): string => $links && $person->url !== '' ? '<a href="'.e($person->url).'" rel="author">'.e($person->name).'</a>' : e($person->name),
            array_values($people),
        ), app()->getLocale());
    }

    public function render(): View
    {
        return view('teme::components.people');
    }
}
