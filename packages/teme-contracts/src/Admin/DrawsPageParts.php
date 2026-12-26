<?php

/**
 * An area that says itself what its page shows, from Teme's ready-made parts, each
 * time the page opens and after a button on it is pressed
 * (docs/guides/developers/plugins/page-parts.md).
 *
 * @package Teme
 * @since   1.38.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * Gives the parts of a page whose manifest says "parts": "plugin". The plugin's area
 * object implements it.
 *
 * @since 1.38.0
 */
interface DrawsPageParts
{
    /**
     * What the page shows now, top to bottom, at most 40 parts with those inside
     * others. Asked each time the page opens, within the area's time budget, so read
     * what you keep; never fetch or work anything out here.
     *
     * @return list<Part>
     *
     * @since 1.38.0
     */
    public function parts(string $page, AreaContext $context): array;

    /**
     * A button of the page was pressed. The answer is shown as a message, and the
     * page asks parts() again. Work that takes longer than a moment belongs in a job.
     *
     * @param  string  $action  as the button names it
     * @param  string  $value  as the button gave it, sent back by the browser: check it
     *
     * @since 1.38.0
     */
    public function pressed(string $page, string $action, string $value, AreaContext $context): FieldAnswer;
}
