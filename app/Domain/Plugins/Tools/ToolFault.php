<?php

/**
 * What went wrong with a plugin's tool, as its fault is recorded (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use RuntimeException;

/**
 * A tool's fault that no throw of the plugin's own carries: a preview or run
 * over its budget, a preview or a read tool that tried to write, an output its schema
 * refuses, or a handler the running plugin doesn't hand over.
 */
final class ToolFault extends RuntimeException
{
    public static function tooSlow(string $tool, string $step, int $milliseconds, int $budget): self
    {
        return new self("The tool {$tool}'s {$step} took {$milliseconds} ms, over its {$budget} ms.");
    }

    public static function triedToWrite(string $tool): self
    {
        return new self("The tool {$tool}'s preview tried to write.");
    }

    public static function readerTriedToWrite(string $tool): self
    {
        return new self("The tool {$tool} tried to write, but it only reads.");
    }

    /**
     * @param  array<string, string>  $errors
     */
    public static function wrongOutput(string $tool, array $errors): self
    {
        return new self("The tool {$tool}'s output doesn't match its schema: ".implode(' ', $errors));
    }

    public static function noHandler(string $tool): self
    {
        return new self("The plugin doesn't hand over the tool {$tool} in this process.");
    }
}
