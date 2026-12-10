<?php

declare(strict_types=1);

namespace Tests\Fixtures\Ai;

use App\Domain\Ai\Agent\AgentTool;
use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Agent\ToolOutcome;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * A tool for tests: answers with what it was given, as the person it ran for,
 * or refuses when told to. Keeps every context it ran with.
 */
final class EchoTool implements AgentTool
{
    /** @var list<ToolCallContext> */
    public array $ran = [];

    public function __construct(private readonly string $id = 'test.echo', private readonly ToolKind $kind = ToolKind::Reads, private readonly ?Closure $answer = null) {}

    public function id(): string
    {
        return $this->id;
    }

    public function kind(): ToolKind
    {
        return $this->kind;
    }

    public function description(): string
    {
        return 'Gives back what it is given.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['text' => $schema->string()->required()];
    }

    public function run(ToolCallContext $context, array $input): ToolOutcome
    {
        $this->ran[] = $context;

        if ($this->answer !== null) {
            return ($this->answer)($context, $input);
        }

        if (($input['text'] ?? '') === 'refuse') {
            return ToolOutcome::refused('not-allowed', 'You may not do that.');
        }

        return ToolOutcome::answered('echo: '.($input['text'] ?? ''), count: 1);
    }
}
