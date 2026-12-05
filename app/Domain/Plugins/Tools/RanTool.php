<?php

/**
 * What a tool's run did, as the caller reads it (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Teme\Contracts\Tools\ToolResult;

/**
 * What RunPluginTool returns: the plugin's result, its output checked, and
 * how many changes its preview listed.
 */
final readonly class RanTool
{
    public function __construct(
        public ToolPlugin $tool,
        public ToolResult $result,
        public int $changes,
    ) {}
}
