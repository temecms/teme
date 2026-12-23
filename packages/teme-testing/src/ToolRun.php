<?php

/**
 * What came of running a plugin's tool in a test: the preview, and the
 * output or the refusal, through the Operations the management API uses.
 *
 * @package Teme
 * @since   2.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Operations\PreviewPluginTool;
use App\Domain\Plugins\Operations\RunPluginTool;
use App\Domain\Plugins\Tools\PluginTools;
use App\Domain\Plugins\Tools\PreviewedTool;
use App\Domain\Plugins\Tools\RanTool;
use App\Domain\Plugins\Tools\ToolRefusal;
use Teme\Contracts\Tools\ToolChange;

final readonly class ToolRun
{
    /**
     * @param  string  $summary  the run's sentence, or the refusal's
     * @param  array<string, mixed>  $output  what the tool answered; empty when it refused
     * @param  list<ToolChange>  $changes  what the preview said it would change; empty for a tool that only reads
     * @param  string|null  $refused  the refusal's kind, such as `refused` or `invalid`, or null when the tool ran
     * @param  array<string, string>  $errors  the input fields refused, each with why
     */
    private function __construct(
        public string $summary,
        public array $output,
        public array $changes,
        public ?string $refused,
        public array $errors,
    ) {}

    /**
     * Previews the tool when it changes things, then runs it.
     *
     * @param  array<string, mixed>  $input
     */
    public static function of(string $code, string $id, array $input, Person $as): self
    {
        $call = fn (?string $token): PluginToolInput => new PluginToolInput($code, $id, $input, null, 'test-key', 'Test', true, (string) $as->id, $token);
        $token = null;
        $changes = [];

        try {
            if (app(PluginTools::class)->find($code, $id)?->tool->writes() === true) {
                $preview = app(PreviewPluginTool::class)->execute($call(null));

                if (! $preview instanceof PreviewedTool) {
                    return self::refusal($preview);
                }

                $token = $preview->token;
                $changes = $preview->preview->changes;
            }

            $ran = app(RunPluginTool::class)->execute($call($token));
        } catch (ToolRefusal $refusal) {
            return self::refusal($refusal);
        }

        return $ran instanceof RanTool
            ? new self($ran->result->summary, $ran->result->output, $changes, null, [])
            : self::refusal($ran);
    }

    private static function refusal(mixed $refusal): self
    {
        return $refusal instanceof ToolRefusal
            ? new self($refusal->getMessage(), [], [], $refusal->kind, $refusal->errors)
            : new self('', [], [], ToolRefusal::FAILED, []);
    }
}
