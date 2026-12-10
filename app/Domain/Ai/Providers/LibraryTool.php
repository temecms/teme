<?php

/**
 * One of core's tools shaped as laravel/ai's tool: the library asks it for
 * its schema and hands it the model's arguments, and it runs the call through
 * the run's session, which is where the call is made as the acting person,
 * recorded and bounded. Its name is the tool's id with dots as underscores,
 * the form every service accepts.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\RunSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class LibraryTool implements Tool
{
    public function __construct(private AgentTool $tool, private RunSession $session) {}

    public function name(): string
    {
        return str_replace('.', '_', $this->tool->id());
    }

    public function description(): string
    {
        return $this->tool->description();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }

    public function handle(Request $request): string
    {
        return $this->session->call($this->tool->id(), $request->all());
    }
}
