<?php

/**
 * `<x-teme::faces :people="$page->authors" :size="40" />`: the pictures of
 * the people a byline names, for a theme to put beside their names.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Comments\CommentPicture;
use App\Domain\Site\ViewModels\Person;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-teme::faces :people="$page->authors" :size="40" />`: each person's
 * picture, round and `size` pixels wide, or their initials when they have
 * none; the first three of several, overlapping (issue 1944). It says
 * nothing to screen readers, so always draw it beside the names. Nothing
 * for nobody. Each is a `.teme-face` in a `.teme-faces`, in core's own
 * layer, so a theme's CSS may change how they look.
 */
final class Faces extends Component
{
    /** The most people drawn. */
    public const int MOST = 3;

    /** @var list<array{url: string|null, initials: string, hue: int}> */
    public array $faces;

    /**
     * @param  array<Person>  $people  the people, as `$page->authors` or `$item->authors` gives them
     * @param  int  $size  how wide each is, in pixels, from 16 to 200
     */
    public function __construct(array $people, public int $size = 40)
    {
        $this->size = max(16, min(200, $size));
        $this->faces = array_map(fn (Person $person): array => [
            'url' => $person->picture['url'] ?? null,
            'initials' => $person->initials,
            'hue' => CommentPicture::hue($person->name),
        ], array_slice(array_values($people), 0, self::MOST));
    }

    public function render(): View
    {
        return view('teme::components.faces');
    }
}
