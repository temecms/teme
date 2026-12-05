<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Toolbox;

use Closure;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolResult;

/**
 * A tool that changes things, and previews them first.
 */
final readonly class WritingTool implements PreviewsChanges, ToolHandler
{
    /**
     * @param  Closure(ToolCall, Toolbox): ToolPreview  $preview
     * @param  Closure(ToolCall, Toolbox): ToolResult  $run
     */
    public function __construct(private Toolbox $plugin, private string $id, private Closure $preview, private Closure $run) {}

    public function preview(ToolCall $call): ToolPreview
    {
        Toolbox::$calls[] = ['preview', $this->id, $call];

        return (Toolbox::$previews[$this->id] ?? $this->preview)($call, $this->plugin);
    }

    public function run(ToolCall $call): ToolResult
    {
        Toolbox::$calls[] = ['run', $this->id, $call];

        return (Toolbox::$runs[$this->id] ?? $this->run)($call, $this->plugin);
    }
}
