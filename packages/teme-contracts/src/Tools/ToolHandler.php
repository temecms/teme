<?php

/**
 * Runs one of a plugin's tools.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

/**
 * Runs one of a plugin's tools. A tool whose manifest says `effect: write`
 * also implements PreviewsChanges. Teme calls run() inside one transaction:
 * a ToolRefused, any other throw, an output its schema refuses, or a run
 * over its budget undoes everything it wrote through Teme's doors.
 *
 * @since 1.17.0
 */
interface ToolHandler
{
    /**
     * Does the work, for the person the call names, and says what it did.
     *
     * @throws ToolRefused when the work can't be done, in one plain sentence the caller reads
     *
     * @since 1.17.0
     */
    public function run(ToolCall $call): ToolResult;
}
