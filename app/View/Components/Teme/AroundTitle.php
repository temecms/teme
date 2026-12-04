<?php

/**
 * `<x-teme::around-title where="before" />`: what plugins place just before or just after an article's
 * title, cleaned; nothing where nothing is placed. A theme puts it either side of its title line.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\View\Components\Teme;

use App\Domain\Site\Insertions\PageInsertions;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Teme\Contracts\Insertions\PagePosition;

/**
 * `<x-teme::around-title where="before" />`: what plugins place just before or just after an article's
 * title, cleaned; nothing where nothing is placed. A theme puts one either side of its title line, and
 * the markup is drawn in the order the plugins gave it.
 *
 * @since next
 */
final class AroundTitle extends Component
{
    /** @var list<string> the cleaned markup drawn at this side of the title */
    public array $html = [];

    /**
     * @param  string  $where  `before` or `after` the title; anything else is `before`
     */
    public function __construct(PageInsertions $insertions, string $where = 'before')
    {
        $at = $where === 'after' ? PagePosition::AFTER_TITLE : PagePosition::BEFORE_TITLE;

        foreach ($insertions->at($at) as $entry) {
            $html = $insertions->draw($entry);

            if (trim($html) !== '') {
                $this->html[] = $html;
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->html !== [];
    }

    public function render(): View
    {
        return view('teme::components.around-title');
    }
}
