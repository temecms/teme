<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Toolbox;

use Closure;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolResult;

/**
 * A tool that only reads, and offers no preview.
 */
final readonly class ReadingTool implements ToolHandler
{
    /**
     * @param  Closure(ToolCall, Toolbox): ToolResult  $run
     */
    public function __construct(private Toolbox $plugin, private string $id, private Closure $run) {}

    public function run(ToolCall $call): ToolResult
    {
        Toolbox::$calls[] = ['run', $this->id, $call];

        return (Toolbox::$runs[$this->id] ?? $this->run)($call, $this->plugin);
    }
}
