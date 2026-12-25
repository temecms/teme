<?php

/**
 * What the admin says about menus when the site changes its theme.
 *
 * @package Teme
 * @since   4.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Menus;

/**
 * What the admin says about menus when the site changes its theme.
 */
final class MenuWords
{
    /**
     * "Your menus came along. 2 places have no menu yet: “Footer” and
     * “Social links”.", each half only when there is something to say.
     *
     * @param  list<string>  $empty  the labels of the places with no menu
     */
    public static function switched(int $carried, array $empty): string
    {
        $words = [];

        if ($carried > 0) {
            $words[] = trans_choice('Your menu came along.|Your menus came along.', $carried);
        }

        if ($empty !== []) {
            // Quoted: a theme's label may hold a colon or a comma of its own.
            $quoted = array_map(fn (string $label): string => "“{$label}”", $empty);
            $last = array_pop($quoted);
            $places = $quoted === [] ? $last : implode(', ', $quoted).' and '.$last;
            $words[] = trans_choice(':count place has no menu yet: :places.|:count places have no menu yet: :places.', count($empty), ['places' => $places]);
        }

        return implode(' ', $words);
    }
}
