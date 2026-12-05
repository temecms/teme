<?php

/**
 * What a tool's preview gives the caller: what a run would change, and the
 * one-use token the run hands back (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use DateTimeImmutable;
use Teme\Contracts\Tools\ToolPreview;

/**
 * What PreviewPluginTool returns: the plugin's preview, the token a run of
 * the same call hands back, and when the token expires.
 */
final readonly class PreviewedTool
{
    public function __construct(
        public ToolPlugin $tool,
        public ToolPreview $preview,
        public string $token,
        public DateTimeImmutable $expiresAt,
    ) {}
}
