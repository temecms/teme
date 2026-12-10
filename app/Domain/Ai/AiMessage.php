<?php

/**
 * One message in a request: the system's instructions or the user's fenced
 * material (AiPrompt). Teme keeps no conversation; only a run with tools sends
 * assistant turns, the plugin's own earlier ones.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai;

final readonly class AiMessage
{
    private function __construct(public string $role, public string $text) {}

    public static function system(string $text): self
    {
        return new self('system', $text);
    }

    /**
     * An earlier answer of the assistant's, which only a run with tools sends.
     *
     * @since 1.24.0
     */
    public static function assistant(string $text): self
    {
        return new self('assistant', $text);
    }

    public static function user(string $text): self
    {
        return new self('user', $text);
    }
}
