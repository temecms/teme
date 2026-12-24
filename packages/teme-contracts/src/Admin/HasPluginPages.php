<?php

/**
 * A plugin that draws its own admin pages (docs/guides/developers/plugins/pages.md):
 * the data each page reads and the actions a person runs from it. Core asks the
 * plugin only after checking the person may open the page.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

use Teme\Contracts\Plugins\ActionAnswer;

/**
 * A plugin's own admin pages: the data each page reads, and the actions a person
 * runs from it.
 *
 * @since 1.21.0
 */
interface HasPluginPages
{
    /**
     * The data a page reads, as JSON-encodable values. Core passes it to the page as
     * its data and reads it again when the page asks.
     *
     * @return array<string, mixed>
     *
     * @since 1.21.0
     * @since 1.32.0 Asked for a part in the editor or the picture picker too, with the open item's ID as `$request->query['item']`.
     * @since 1.33.0 Asked for a part on Home, above a list, in a file's details and under a Settings page too, with the open file's ID as `$request->query['media']`.
     * @since 1.35.0 Asked for a part on any screen, and for the plugin's own version of a screen, too.
     */
    public function pageProps(string $page, PageRequest $request): array;

    /**
     * Runs an action a person asked for from a page, and says whether it was accepted.
     *
     * @param  array<string, mixed>  $input  what the page sent with the action
     *
     * @since 1.21.0
     * @since 1.32.0 Asked for a part in the editor or the picture picker too, with the open item's ID as `$request->query['item']`.
     * @since 1.33.0 Asked for a part on Home, above a list, in a file's details and under a Settings page too, with the open file's ID as `$request->query['media']`.
     * @since 1.35.0 Asked for a part on any screen, and for the plugin's own version of a screen, too.
     */
    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer;
}
