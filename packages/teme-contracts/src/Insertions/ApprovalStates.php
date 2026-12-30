<?php

/**
 * Says what became of the websites and inline scripts a plugin asked for.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Insertions;

/**
 * Says what became of the websites and inline scripts a plugin asked for
 * with WebsiteSuggestions and InlineScripts, or saved in a code field. It
 * only reads, and only the plugin's own. Offered to a plugin granted
 * content.insert or pages.insert.
 *
 * @since 1.42.0
 */
interface ApprovalStates
{
    /**
     * It waits for a person who may change site code.
     *
     * @since 1.42.0
     */
    public const string WAITING = 'waiting';

    /**
     * A person allowed it, so pages may load or run it.
     *
     * @since 1.42.0
     */
    public const string ALLOWED = 'allowed';

    /**
     * A person refused it.
     *
     * @since 1.42.0
     */
    public const string REFUSED = 'refused';

    /**
     * The state of a website for this kind, by its own name or under an
     * allowed wildcard; null when it was never asked for.
     *
     * @param  string  $kind  one of WebsiteSuggestions' kinds
     * @param  string  $host  a website's name, such as ads.example.com
     *
     * @since 1.42.0
     */
    public function website(string $kind, string $host): ?string;

    /**
     * The state of an inline script, by its exact text; null when it was
     * never asked for.
     *
     * @param  string  $script  the script's text, as written between its tags
     *
     * @since 1.42.0
     */
    public function script(string $script): ?string;
}
