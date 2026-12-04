<?php

/**
 * Suggests an outside website a plugin's markup loads from, for a person
 * who may change site code to allow or refuse.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Insertions;

use Teme\Contracts\Content\WriteRefused;

/**
 * Suggests an outside website a plugin's markup loads from, such as the
 * network an ad's script fetches more from at run time. A suggestion only
 * waits, under the plugin's code fields and on Settings › Site code, until
 * a person who may change site code allows or refuses it; a plugin never
 * can allow one, and nothing joins a page's policy until a person does.
 * Offered to a plugin granted content.insert or pages.insert.
 *
 * @since 1.11.0
 */
interface WebsiteSuggestions
{
    /**
     * The kind for a website the markup loads scripts from.
     *
     * @since 1.11.0
     */
    public const string SCRIPT = 'script';

    /**
     * The kind for a website the markup draws frames from.
     *
     * @since 1.11.0
     */
    public const string FRAME = 'frame';

    /**
     * The kind for a website the markup loads pictures from.
     *
     * @since 1.11.0
     */
    public const string IMAGE = 'img';

    /**
     * The kind for a website the markup's scripts send data to or fetch from.
     *
     * @since 1.11.0
     */
    public const string CONNECTION = 'connect';

    /**
     * Suggests that pages drawing this plugin's markup may load this kind
     * from this website; nothing when it already waits, was allowed or was
     * refused.
     *
     * @param  string  $kind  one of SCRIPT, FRAME, IMAGE or CONNECTION
     * @param  string  $host  a website's name, such as ads.example.com, or *.example.com for every website under a registrable domain
     * @param  string  $note  what the person deciding reads about why, up to 200 characters
     *
     * @throws WriteRefused when the website is not one a person could allow, or 20 of the plugin's suggestions already wait
     *
     * @since 1.11.0
     */
    public function suggest(string $kind, string $host, string $note = ''): void;
}
