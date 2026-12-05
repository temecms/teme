<?php

/**
 * One call of a plugin's tool: what was asked, by whom and through which key.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

/**
 * One call of a plugin's tool: the tool's id, its input, already checked
 * against the tool's input schema, the person the API key acts for, the
 * caller as `api:<key name>`, and the caller's reason, when it gave one.
 *
 * @since 1.17.0
 */
final readonly class ToolCall
{
    /**
     * @param  string  $tool  the tool's id, as the manifest declares it
     * @param  array<string, mixed>  $input  the input, checked against the tool's input schema
     * @param  string  $personId  the person the plugin acts for, to pass to Teme's doors
     * @param  string  $caller  who called: `api:` and the key's name
     * @param  string|null  $reason  why, in the caller's words, at most 200 characters
     *
     * @since 1.17.0
     */
    public function __construct(
        public string $tool,
        public array $input,
        public string $personId,
        public string $caller,
        public ?string $reason = null,
    ) {}
}
