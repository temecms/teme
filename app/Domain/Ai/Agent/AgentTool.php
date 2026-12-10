<?php

/**
 * One tool the assistant may call during a run. It runs as the acting
 * person, with exactly their rights, and answers in text; a refusal is an
 * outcome, never an exception. No tool changes the site: the ones that write
 * only store a proposal for a person to approve.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

interface AgentTool
{
    /**
     * Its id, such as content.search; also the key of its switch in Settings › AI.
     */
    public function id(): string;

    public function kind(): ToolKind;

    /**
     * What it does, in one line the model reads and Settings › AI shows.
     */
    public function description(): string;

    /**
     * Its arguments, as laravel/ai's schema types.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array;

    /**
     * Runs the call for the person in the context.
     *
     * @param  array<string, mixed>  $input
     */
    public function run(ToolCallContext $context, array $input): ToolOutcome;
}
