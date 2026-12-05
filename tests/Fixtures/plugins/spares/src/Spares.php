<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Spares;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolResult;

/**
 * A fixture plugin with one tool whose id is also one of Toolbox's, and
 * whose preview says the same, so only the plugin tells a token apart.
 */
final class Spares implements HasTools, Plugin
{
    /** @var list<string> each call it received: preview or run */
    public static array $calls = [];

    public function register(Hooks $hooks): void {}

    /**
     * @return array<string, ToolHandler>
     */
    public function tools(): array
    {
        return ['add-note' => new class implements PreviewsChanges, ToolHandler
        {
            public function preview(ToolCall $call): ToolPreview
            {
                Spares::$calls[] = 'preview';

                return new ToolPreview('Adds one note.');
            }

            public function run(ToolCall $call): ToolResult
            {
                Spares::$calls[] = 'run';

                return new ToolResult('Added nothing.');
            }
        }];
    }
}
