<?php

/**
 * One tool of an enabled plugin granted tools (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Teme\Contracts\Tools\ToolHandler;
use Throwable;

/**
 * One tool of an enabled plugin granted tools: the plugin's Composer name,
 * code and label, the tool as declared, and its handler while the plugin
 * runs in this process, or why the plugin couldn't hand it over.
 */
final readonly class ToolPlugin
{
    public function __construct(
        public string $name,
        public string $code,
        public string $plugin,
        public DeclaredTool $tool,
        public ?ToolHandler $handler,
        public ?Throwable $failure = null,
    ) {}

    /**
     * The permission a person needs, or null when only administrators may run it.
     */
    public function ability(): ?string
    {
        return $this->tool->ability($this->code);
    }
}
