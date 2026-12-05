<?php

/**
 * A plugin whose manifest declares tools, run from the management API.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

/**
 * A plugin whose manifest declares tools under `contributes.tools`: work a
 * caller of the management API may run, with a preview first when it
 * changes things (issue 785). Needs the tools capability.
 *
 * @since 1.17.0
 */
interface HasTools
{
    /**
     * The plugin's tools, keyed by the ids its manifest declares; exactly
     * those ids, checked when the plugin is enabled.
     *
     * @return array<string, ToolHandler>
     *
     * @since 1.17.0
     */
    public function tools(): array;
}
