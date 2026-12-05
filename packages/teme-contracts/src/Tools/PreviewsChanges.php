<?php

/**
 * Says what a tool would change, without changing it.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

/**
 * Says what a tool would change, without changing it. Required of every
 * tool whose manifest says `effect: write`. Teme calls preview() in a
 * transaction it always rolls back, while every door refuses to write, and
 * again just before a run: a run whose preview differs from the one the
 * caller saw is refused.
 *
 * @since 1.17.0
 */
interface PreviewsChanges
{
    /**
     * What running the call would change, the same each time for the same
     * call and the same site.
     *
     * @throws ToolRefused when the work couldn't be done, in one plain sentence the caller reads
     *
     * @since 1.17.0
     */
    public function preview(ToolCall $call): ToolPreview;
}
