<?php

/**
 * The plugin tools a management API key may call (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ApiCaller;
use App\Domain\Plugins\Tools\PluginTools;
use App\Domain\Plugins\Tools\ToolPlugin;
use App\Domain\Plugins\Tools\ToolSchema;

/**
 * Lists the plugin tools a key and its person may call: none for a key not
 * given tools.run, else every tool of an enabled plugin granted tools whose
 * permission the person holds, or, for a tool that names none, every tool
 * when the person is an administrator.
 */
final readonly class CallableTools
{
    public function __construct(private PluginTools $tools) {}

    /**
     * Each tool as the API lists it: its plugin, id, label, description,
     * effect, whether it is destructive, and its input and output schemas.
     *
     * @return list<array{plugin: string, plugin_label: string, tool: string, label: string, description: string, effect: string, destructive: bool, input: array<string, mixed>, output: array<string, mixed>}>
     */
    public function for(ApiCaller $caller): array
    {
        if (! $caller->may(ApiAbility::ToolsRun)) {
            return [];
        }

        return array_map(fn (ToolPlugin $tool): array => [
            'plugin' => $tool->code,
            'plugin_label' => $tool->plugin,
            'tool' => $tool->tool->id,
            'label' => $tool->tool->label,
            'description' => $tool->tool->description,
            'effect' => $tool->tool->effect,
            'destructive' => $tool->tool->destructive,
            'input' => ToolSchema::published($tool->tool->input),
            'output' => ToolSchema::published($tool->tool->output),
        ], $this->tools->forPerson($caller->personId));
    }
}
